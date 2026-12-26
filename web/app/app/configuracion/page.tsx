"use client";

import { useEffect, useState, type FormEvent } from "react";
import { PageHead } from "@/components/shell";
import { BlockedFlag, Field, Load, useAction, useApi } from "@/components/ui";
import { api } from "@/lib/api";

type Settings = {
  agency: { name: string; legal_name: string | null; tax_id: string | null; timezone: string; slug: string };
  branding: { display_name: string; primary_color: string | null; report_footer: string | null; custom_domain: string | null } | null;
  alert_rules: { id: string; kind: string; threshold: string | null; is_active: boolean }[];
};
const RULE: Record<string, string> = { reach_drop: "Caída del alcance (%)", cost_per_result_spike: "Subida del costo por resultado (%)", connection_expiring: "Conexión por vencer", keyword_waste: "Palabras clave que gastan sin convertir (S/)", post_outperform: "Publicación que supera el promedio (%)", commercial_date: "Fecha comercial próxima", sc_issue: "Problema en Search Console" };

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
          <div className="grid cols-2">
            <section className="panel cfg-form"><div className="panel-h"><h2 className="grow">Datos de la agencia</h2></div>
              <form onSubmit={saveA} noValidate>
                <Field label="Nombre" id="cf-n"><input className="input" id="cf-n" value={a.name} onChange={(e) => setA({ ...a, name: e.target.value })} /></Field>
                <Field label="Razón social" id="cf-l"><input className="input" id="cf-l" value={a.legal_name} onChange={(e) => setA({ ...a, legal_name: e.target.value })} /></Field>
                <Field label="RUC" id="cf-r" hint="11 dígitos"><input className="input" id="cf-r" inputMode="numeric" maxLength={11} value={a.tax_id} onChange={(e) => setA({ ...a, tax_id: e.target.value.replace(/\D/g, "") })} /></Field>
                <p className="fhint">Zona horaria: {d.agency.timezone} · Portal: {d.agency.slug}</p>
                <button className="btn primary" disabled={busy}>Guardar</button>
              </form>
            </section>
            <section className="panel cfg-form"><div className="panel-h"><h2 className="grow">Marca blanca</h2></div>
              <form onSubmit={saveB} noValidate>
                <Field label="Nombre visible para tus clientes" id="cf-d"><input className="input" id="cf-d" value={b.display_name} onChange={(e) => setB({ ...b, display_name: e.target.value })} /></Field>
                <Field label="Color principal" id="cf-c"><input id="cf-c" type="color" value={b.primary_color} onChange={(e) => setB({ ...b, primary_color: e.target.value })} style={{ width: 64, height: 40 }} /></Field>
                <Field label="Pie de los reportes" id="cf-f"><input className="input" id="cf-f" value={b.report_footer} onChange={(e) => setB({ ...b, report_footer: e.target.value })} maxLength={300} /></Field>
                <div style={{ border: "1px solid var(--line)", borderRadius: 12, padding: 12, marginBottom: 14 }} aria-label="Vista previa"><span className="lbl">Vista previa</span><div className="row-actions"><span className="u-av" style={{ background: b.primary_color, color: "#fff" }} aria-hidden="true">{b.display_name.slice(0, 2).toUpperCase()}</span><b>{b.display_name}</b></div></div>
                <button className="btn primary" disabled={busy}>Guardar</button>
              </form>
              <p className="notice" style={{ marginTop: 14 }}><BlockedFlag>Pendiente</BlockedFlag><span>El logo, el dominio propio y el correo con tu dominio (plan Pro) aún no están disponibles en esta versión.</span></p>
            </section>
            <section className="panel span-2"><div className="panel-h"><h2 className="grow">Reglas de alertas</h2></div>
              {d.alert_rules.map((r) => (
                <div className="row-actions" key={r.id} style={{ padding: "8px 0", borderBottom: "1px solid var(--line)" }}>
                  <label className="check grow"><input type="checkbox" checked={r.is_active} onChange={(e) => run(() => api("/settings/alert-rules/" + r.id, { method: "PUT", body: { is_active: e.target.checked, threshold: r.threshold } }).then(q.reload), "Regla actualizada")} /> {RULE[r.kind] ?? r.kind}</label>
                  {r.threshold !== null && <span className="num">{Number(r.threshold)}</span>}
                </div>
              ))}
              <p className="fhint">Las alertas automáticas se generan cuando la sincronización de métricas esté activa (pendiente).</p>
            </section>
          </div>
        )}
      </Load>
    </>
  );
}
