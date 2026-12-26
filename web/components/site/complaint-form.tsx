"use client";

import { useState, type FormEvent } from "react";
import { ApiError, api } from "@/lib/api";
import { date } from "@/lib/format";

const init = { names: "", doc_type: "DNI", doc_number: "", address: "", phone: "", email: "", is_minor: false, guardian_name: "", guardian_doc: "", good_type: "servicio", amount: "", good_desc: "", kind: "reclamo", detail: "", request: "", confirm: false, website: "" };

export function ComplaintForm({ company }: { company: { name: string; ruc: string; address: string | null } | null }) {
  const [f, setF] = useState(init);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  const [done, setDone] = useState<null | { number: string; due_on: string }>(null);
  const set = (k: keyof typeof init) => (e: { target: { value: string } }) => setF((v) => ({ ...v, [k]: e.target.value }));

  async function submit(e: FormEvent) {
    e.preventDefault();
    const er: Record<string, string> = {};
    if (f.names.trim().length < 3) er.consumer_name = "Escribe tus nombres y apellidos.";
    if (!/^[A-Za-z0-9]{6,15}$/.test(f.doc_number.trim())) er.doc_number = "Escribe un número de documento válido.";
    if (f.address.trim().length < 5) er.address = "Escribe tu domicilio.";
    if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(f.email.trim())) er.email = "Escribe un correo válido";
    if (f.is_minor && (!f.guardian_name.trim() || !f.guardian_doc.trim())) er.guardian_name = "Indica los datos del padre, madre o tutor.";
    if (f.good_desc.trim().length < 3) er.good_desc = "Describe el producto o servicio.";
    if (f.detail.trim().length < 10) er.detail = "Cuéntanos qué ocurrió (mínimo 10 caracteres).";
    if (f.request.trim().length < 5) er.request = "Indica qué solicitas.";
    if (!f.confirm) er.confirm = "Confirma que los datos son correctos.";
    setErrors(er);
    if (Object.keys(er).length) { document.getElementById("lr-" + Object.keys(er)[0])?.focus(); return; }
    setBusy(true);
    try {
      const r = await api<{ number: string; due_on: string }>("/public/complaints", { body: {
        kind: f.kind, consumer_name: f.names.trim(), doc_type: f.doc_type, doc_number: f.doc_number.trim(), address: f.address.trim(), email: f.email.trim(), phone: f.phone.trim() || null,
        is_minor: f.is_minor, guardian_name: f.guardian_name.trim() || null, guardian_doc: f.guardian_doc.trim() || null, good_type: f.good_type, good_desc: f.good_desc.trim(),
        amount: f.amount === "" ? null : Number(f.amount), detail: f.detail.trim(), request: f.request.trim(), confirm: true, ...(f.website ? { website: f.website } : {}) } });
      setDone(r);
    } catch (err) {
      const a = err instanceof ApiError ? err : null;
      setErrors({ form: a?.message ?? "Ocurrió un error. Inténtalo de nuevo.", ...(a?.errors ? Object.fromEntries(Object.entries(a.errors).map(([k, v]) => [k, v[0]!])) : {}) });
    } finally { setBusy(false); }
  }

  if (done) {
    return (
      <div className="panel lr-sheet" role="status">
        <h2>Hoja de reclamación registrada</h2>
        <dl className="lr-dl"><dt>Número</dt><dd className="num"><b>{done.number}</b></dd><dt>Respuesta a más tardar</dt><dd>{date(done.due_on)}</dd></dl>
        <p>Guarda el número de tu hoja. Te responderemos al correo que indicaste dentro del plazo legal de 15 días hábiles.</p>
        <button className="btn" onClick={() => window.print()}>Imprimir constancia</button>
      </div>
    );
  }
  const err = (k: string) => (errors[k] ? <p className="ferr" role="alert">{errors[k]}</p> : null);
  return (
    <form className="panel lr-form" onSubmit={submit} noValidate>
      {company && <div className="lr-prov"><b>{company.name}</b><span>RUC {company.ruc}{company.address ? " · " + company.address : ""}</span><span>Fecha: {date(new Date().toISOString())} · N.° se asigna al enviar</span></div>}
      <h2>1. Identificación del consumidor</h2>
      <div className="grid cols-2" style={{ gap: 12 }}>
        <div className="field"><label htmlFor="lr-consumer_name">Nombres y apellidos *</label><input className="input" id="lr-consumer_name" value={f.names} onChange={set("names")} autoComplete="name" />{err("consumer_name")}</div>
        <div className="field"><label htmlFor="lr-td">Tipo de documento *</label><select className="select" id="lr-td" value={f.doc_type} onChange={set("doc_type")}><option value="DNI">DNI</option><option value="CE">Carné de extranjería</option><option value="Pasaporte">Pasaporte</option><option value="RUC">RUC</option></select></div>
        <div className="field"><label htmlFor="lr-doc_number">Número de documento *</label><input className="input" id="lr-doc_number" value={f.doc_number} onChange={set("doc_number")} />{err("doc_number")}</div>
        <div className="field"><label htmlFor="lr-address">Domicilio *</label><input className="input" id="lr-address" value={f.address} onChange={set("address")} autoComplete="street-address" />{err("address")}</div>
        <div className="field"><label htmlFor="lr-tel">Teléfono</label><input className="input" id="lr-tel" type="tel" value={f.phone} onChange={set("phone")} autoComplete="tel" /></div>
        <div className="field"><label htmlFor="lr-email">Correo electrónico *</label><input className="input" id="lr-email" type="email" value={f.email} onChange={set("email")} autoComplete="email" />{err("email")}</div>
      </div>
      <label className="check"><input type="checkbox" checked={f.is_minor} onChange={(e) => setF((v) => ({ ...v, is_minor: e.target.checked }))} /> Soy menor de edad</label>
      {f.is_minor && (
        <div className="grid cols-2" style={{ gap: 12 }}>
          <div className="field"><label htmlFor="lr-guardian_name">Padre, madre o tutor *</label><input className="input" id="lr-guardian_name" value={f.guardian_name} onChange={set("guardian_name")} />{err("guardian_name")}</div>
          <div className="field"><label htmlFor="lr-gd">Documento del tutor *</label><input className="input" id="lr-gd" value={f.guardian_doc} onChange={set("guardian_doc")} /></div>
        </div>
      )}
      <h2>2. Identificación del bien contratado</h2>
      <div className="grid cols-2" style={{ gap: 12 }}>
        <div className="field"><label htmlFor="lr-tb">Tipo *</label><select className="select" id="lr-tb" value={f.good_type} onChange={set("good_type")}><option value="servicio">Servicio</option><option value="producto">Producto</option></select></div>
        <div className="field"><label htmlFor="lr-mo">Monto reclamado (S/)</label><input className="input" id="lr-mo" type="number" min="0" step="0.01" value={f.amount} onChange={set("amount")} /></div>
        <div className="field"><label htmlFor="lr-good_desc">Descripción *</label><input className="input" id="lr-good_desc" value={f.good_desc} onChange={set("good_desc")} placeholder="Ej.: Plan Agencia, soporte, facturación" />{err("good_desc")}</div>
      </div>
      <h2>3. Detalle de la reclamación</h2>
      <fieldset className="lr-tipo" style={{ border: 0, padding: 0, margin: 0 }}>
        <legend className="sr-only">Tipo</legend>
        <label className="pay-o"><input type="radio" name="lr-t" checked={f.kind === "reclamo"} onChange={() => setF((v) => ({ ...v, kind: "reclamo" }))} /><span><b>Reclamo</b><small>Disconformidad con el producto o servicio.</small></span></label>
        <label className="pay-o"><input type="radio" name="lr-t" checked={f.kind === "queja"} onChange={() => setF((v) => ({ ...v, kind: "queja" }))} /><span><b>Queja</b><small>Malestar con la atención recibida, sin relación directa con el producto o servicio.</small></span></label>
      </fieldset>
      <div className="field"><label htmlFor="lr-detail">Detalle *</label><textarea className="input" id="lr-detail" rows={4} value={f.detail} onChange={set("detail")} />{err("detail")}</div>
      <div className="field"><label htmlFor="lr-request">Pedido del consumidor *</label><textarea className="input" id="lr-request" rows={3} value={f.request} onChange={set("request")} />{err("request")}</div>
      <div style={{ position: "absolute", left: -9999 }} aria-hidden="true"><label>No completar<input tabIndex={-1} autoComplete="off" value={f.website} onChange={set("website")} /></label></div>
      <label className="check"><input type="checkbox" id="lr-confirm" checked={f.confirm} onChange={(e) => setF((v) => ({ ...v, confirm: e.target.checked }))} /> Declaro que los datos son verdaderos y acepto recibir la respuesta en el correo indicado.</label>
      {err("confirm")}
      <p className="fhint">* Campos obligatorios. La respuesta se envía en un plazo máximo de 15 días hábiles. Tus datos se usan solo para atender este reclamo y se conservan 2 años.</p>
      {errors.form && <p className="form-err" role="alert">{errors.form}</p>}
      <div className="actions" style={{ justifyContent: "flex-start" }}><button className="btn primary" type="submit" disabled={busy}>{busy ? "Enviando…" : "Enviar hoja de reclamación"}</button></div>
    </form>
  );
}
