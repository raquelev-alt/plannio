"use client";

import { useEffect, useState, type FormEvent } from "react";
import { PageHead } from "@/components/shell";
import { BlockedFlag, Field, Icon, Load, useAction, useApi } from "@/components/ui";
import { api } from "@/lib/api";

type Settings = {
  agency: { name: string; legal_name: string | null; tax_id: string | null; timezone: string; slug: string };
  branding: { display_name: string; primary_color: string | null; report_footer: string | null; custom_domain: string | null } | null;
  alert_rules: { id: string; kind: string; threshold: number | null; window_days: number; is_active: boolean }[];
};
const RULE: Record<string, string> = { reach_drop: "Baja el alcance de una marca", cost_per_result_spike: "Sube el costo por resultado de una campaña", connection_expiring: "Una conexión vence o deja de funcionar", post_outperform: "Una publicación supera su promedio", commercial_date: "Se acerca una fecha comercial sin contenido" };

const SECTIONS = [["agencia", "Datos de la agencia", "store"], ["marca-blanca", "Marca blanca", "globe"], ["alertas", "Reglas de alertas", "bell"]] as const;

// CFG-01, CFG-02 y CFG-04 · Datos de la agencia, marca blanca (logo, color, nombre visible) y reglas de alertas.
export default function Configuracion() {
  const q = useApi<Settings>("/settings");
  const { run, busy } = useAction();
  const [a, setA] = useState({ name: "", legal_name: "", tax_id: "" });
  const [b, setB] = useState({ display_name: "", primary_color: "#3B5BFD", report_footer: "" });
  useEffect(() => {
    if (!q.data) return;
    setA({ name: q.data.agency.name, legal_name: q.data.agency.legal_name ?? "", tax_id: q.data.agency.tax_id ?? "" });
    setB({ display_name: q.data.branding?.display_name ?? q.data.agency.name, primary_color: q.data.branding?.primary_color ?? "#3B5BFD", report_footer: q.data.branding?.report_footer ?? "" });
  }, [q.data]);
  const saveA = (e: FormEvent) => { e.preventDefault(); void run(() => api("/settings", { method: "PUT", body: { ...a, tax_id: a.tax_id || null } }).then(q.reload), "Datos de la agencia guardados"); };
  const saveB = (e: FormEvent) => { e.preventDefault(); void run(() => api("/settings/branding", { method: "PUT", body: b }).then(q.reload), "Marca blanca guardada"); };
  return (
    <>
      <PageHead title="Configuración" text="Datos de tu agencia y cómo la ven tus clientes." />
      <Load q={q}>
        {(d) => (
          <div className="cfg">
            <nav className="cfg-nav" aria-label="Secciones de configuración">{SECTIONS.map(([k, t, ic]) => <a key={k} href={"#" + k}><Icon name={ic} size={17} />{t}</a>)}</nav>
            <div className="cfg-main">
              <section className="panel" id="agencia"><div className="panel-h"><div><h2>Datos de la agencia</h2><p>Se usan en tus comprobantes y en los documentos legales.</p></div></div>
                <form onSubmit={saveA} noValidate>
                  <div className="form-2"><Field label="Nombre" id="cf-n"><input className="input" id="cf-n" value={a.name} onChange={(e) => setA({ ...a, name: e.target.value })} /></Field>
                    <Field label="RUC" id="cf-r" hint="11 dígitos"><input className="input" id="cf-r" inputMode="numeric" maxLength={11} value={a.tax_id} onChange={(e) => setA({ ...a, tax_id: e.target.value.replace(/\D/g, "") })} /></Field></div>
                  <Field label="Razón social" id="cf-l"><input className="input" id="cf-l" value={a.legal_name} onChange={(e) => setA({ ...a, legal_name: e.target.value })} /></Field>
                  <dl className="facts"><div><dt>Zona horaria</dt><dd>{d.agency.timezone}</dd></div><div><dt>Portal de clientes</dt><dd>{d.agency.slug}</dd></div></dl>
                  <div className="save"><button className="btn primary" disabled={busy}>Guardar</button></div>
                </form>
              </section>
              <section className="panel" id="marca-blanca"><div className="panel-h"><div><h2>Marca blanca</h2><p>Cómo ven tu agencia los clientes que entran al portal.</p></div></div>
                <div className="cfg-two">
                  <form onSubmit={saveB} noValidate>
                    <Field label="Nombre visible para tus clientes" id="cf-d"><input className="input" id="cf-d" value={b.display_name} onChange={(e) => setB({ ...b, display_name: e.target.value })} /></Field>
                    <Field label="Color principal" id="cf-c"><input id="cf-c" type="color" value={b.primary_color} onChange={(e) => setB({ ...b, primary_color: e.target.value })} /></Field>
                    <Field label="Pie de los reportes" id="cf-f"><input className="input" id="cf-f" value={b.report_footer} onChange={(e) => setB({ ...b, report_footer: e.target.value })} maxLength={300} /></Field>
                    <div className="save"><button className="btn primary" disabled={busy}>Guardar</button></div>
                  </form>
                  <figure className="wl" aria-label="Vista previa del portal"><div className="wl-top"><span style={{ background: b.primary_color }}>{b.display_name.slice(0, 2).toUpperCase()}</span><b>{b.display_name || "Tu agencia"}</b></div><div className="wl-body"><i /><i /><div><u /><u /><u /></div><em style={{ background: b.primary_color }} /></div><figcaption>{b.report_footer || "Así se verá el portal de tus clientes"}</figcaption></figure>
                </div>
                <p className="notice" style={{ margin: "18px 0 0" }}><BlockedFlag>Pendiente</BlockedFlag><span>El logo, el dominio propio y el correo con tu dominio (plan Pro) aún no están disponibles en esta versión.</span></p>
              </section>
              <section className="panel" id="alertas"><div className="panel-h"><div><h2>Reglas de alertas</h2><p>Qué situaciones quieres que Plannio te avise.</p></div></div>
                <ul className="plain">{d.alert_rules.map((r) => (
                  <li key={r.id}><label className="tgl"><input type="checkbox" checked={r.is_active} onChange={(e) => run(() => api("/settings/alert-rules/" + r.id, { method: "PUT", body: { is_active: e.target.checked, threshold: r.threshold } }).then(q.reload), "Regla actualizada")} /><i aria-hidden="true" /><span>{RULE[r.kind] ?? r.kind}<small className="faint" style={{ display: "block" }}>{r.kind === "commercial_date" || r.kind === "connection_expiring" ? `Con ${r.window_days} días de anticipación` : `Compara los últimos ${r.window_days} días`}</small></span></label>
                    {r.threshold !== null && <span className="al-th"><input className="input" type="number" min={1} max={1000} aria-label={`Porcentaje para «${RULE[r.kind] ?? r.kind}»`} defaultValue={r.threshold} onBlur={(e) => { const v = Number(e.target.value); if (v > 0 && v !== r.threshold) void run(() => api("/settings/alert-rules/" + r.id, { method: "PUT", body: { is_active: r.is_active, threshold: v } }).then(q.reload), "Regla actualizada"); }} />%</span>}</li>
                ))}</ul>
                <p className="fhint">Plannio las revisa cada hora con los datos de tus cuentas reales y avisa al equipo de cada marca.</p>
              </section>
            </div>
          </div>
        )}
      </Load>
    </>
  );
}
