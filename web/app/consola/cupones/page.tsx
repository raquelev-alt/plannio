"use client";

import { useState, type FormEvent } from "react";
import { PageHead } from "@/components/shell";
import { useSession } from "@/components/session";
import { Empty, Field, Load, Modal, Pill, useAction, useApi } from "@/components/ui";
import { ApiError, api } from "@/lib/api";
import { date } from "@/lib/format";

type C = { id: string; code: string; percent_off: number; months: number; max_uses: number; used_count: number; valid_until: string; is_active: boolean };

// PLA-03 · Cupones de descuento.
export default function Cupones() {
  const { staffCan } = useSession();
  const q = useApi<{ data: C[] }>("/console/coupons");
  const { run } = useAction();
  const [open, setOpen] = useState(false);
  const [f, setF] = useState({ code: "", percent_off: "20", months: "3", max_uses: "100", valid_until: "" });
  const [error, setError] = useState("");
  const edit = staffCan("coupons.manage");
  async function create(e: FormEvent) {
    e.preventDefault();
    setError("");
    try { await api("/console/coupons", { body: { code: f.code.trim().toUpperCase(), percent_off: Number(f.percent_off), months: Number(f.months), max_uses: Number(f.max_uses), valid_until: f.valid_until } }); setOpen(false); q.reload(); }
    catch (err) { setError(err instanceof ApiError ? (err.errors ? Object.values(err.errors)[0]![0]! : err.message) : "Ocurrió un error."); }
  }
  return (
    <>
      <PageHead title="Cupones" text="Descuentos por porcentaje durante los primeros meses.">{edit && <button className="btn primary" onClick={() => setOpen(true)}>Nuevo cupón</button>}</PageHead>
      <Load q={q} empty={(d) => (d.data.length === 0 ? <Empty title="Aún no hay cupones" text="Crea un cupón para una campaña o un lanzamiento." /> : null)}>
        {(d) => (
          <section className="panel"><div className="table-wrap" tabIndex={0} role="region" aria-label="Cupones">
            <table><thead><tr><th>Código</th><th className="r">Descuento</th><th className="r">Meses</th><th className="r">Usos</th><th>Vence</th><th>Estado</th><th /></tr></thead>
              <tbody>{d.data.map((c) => <tr key={c.id}><td className="num"><b>{c.code}</b></td><td className="r num">{c.percent_off} %</td><td className="r num">{c.months}</td><td className="r num">{c.used_count} de {c.max_uses}</td><td className="num">{date(c.valid_until)}</td><td><Pill status={c.is_active ? "active" : "disabled"} label={c.is_active ? "Activo" : "Apagado"} /></td>
                <td className="r">{edit && <button className="btn small ghost" onClick={() => run(() => api("/console/coupons/" + c.id, { method: "PUT", body: { is_active: !c.is_active } }).then(q.reload), c.is_active ? "Cupón apagado" : "Cupón activado")}>{c.is_active ? "Apagar" : "Activar"}<span className="sr-only"> {c.code}</span></button>}</td></tr>)}</tbody></table>
          </div></section>
        )}
      </Load>
      {open && (
        <Modal title="Nuevo cupón" onClose={() => setOpen(false)}>
          <form onSubmit={create} noValidate>
            <Field label="Código" id="cp-c" hint="De 4 a 20 letras mayúsculas o números." error={error}><input className="input" id="cp-c" value={f.code} onChange={(e) => setF({ ...f, code: e.target.value.toUpperCase() })} /></Field>
            <Field label="Descuento (%)" id="cp-p"><input className="input" id="cp-p" type="number" min="1" max="100" value={f.percent_off} onChange={(e) => setF({ ...f, percent_off: e.target.value })} /></Field>
            <Field label="Meses con descuento" id="cp-m"><input className="input" id="cp-m" type="number" min="1" max="12" value={f.months} onChange={(e) => setF({ ...f, months: e.target.value })} /></Field>
            <Field label="Usos máximos" id="cp-u"><input className="input" id="cp-u" type="number" min="1" value={f.max_uses} onChange={(e) => setF({ ...f, max_uses: e.target.value })} /></Field>
            <Field label="Válido hasta" id="cp-v"><input className="input" id="cp-v" type="date" value={f.valid_until} onChange={(e) => setF({ ...f, valid_until: e.target.value })} /></Field>
            <div className="actions"><button className="btn" type="button" onClick={() => setOpen(false)}>Cancelar</button><button className="btn primary">Crear cupón</button></div>
          </form>
        </Modal>
      )}
    </>
  );
}
