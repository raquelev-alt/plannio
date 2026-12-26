"use client";

import { useEffect, useState, type FormEvent } from "react";
import { PageHead } from "@/components/shell";
import { BlockedFlag, Field, Icon, Load, useAction, useApi } from "@/components/ui";
import { api } from "@/lib/api";

type Settings = {
  agency: { name: string; legal_name: string | null; tax_id: string | null; timezone: string; slug: string };
  branding: { display_name: string; primary_color: string | null; report_footer: string | null; custom_domain: string | null } | null;
  alert_rules: { id: string; kind: string; threshold: string | null; is_active: boolean }[];
};
const RULE: Record<string, string> = { reach_drop: "Caída del alcance (%)", cost_per_result_spike: "Subida del costo por resultado (%)", connection_expiring: "Conexión por vencer", keyword_waste: "Palabras clave que gastan sin convertir (S/)", post_outperform: "Publicación que supera el promedio (%)", commercial_date: "Fecha comercial próxima", sc_issue: "Problema en Search Console" };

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
                  <li key={r.id}><label className="tgl"><input type="checkbox" checked={r.is_active} onChange={(e) => run(() => api("/settings/alert-rules/" + r.id, { method: "PUT", body: { is_active: e.target.checked, threshold: r.threshold } }).then(q.reload), "Regla actualizada")} /><i aria-hidden="true" /><span>{RULE[r.kind] ?? r.kind}</span></label>{r.threshold !== null && <b className="num">{Number(r.threshold)}</b>}</li>
                ))}</ul>
                <p className="fhint">Las alertas automáticas se generan cuando la sincronización de métricas esté activa (pendiente).</p>
              </section>
            </div>
          </div>
        )}
      </Load>
    </>
  );
}
