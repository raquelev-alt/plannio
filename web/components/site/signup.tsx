"use client";

import Link from "next/link";
import { useEffect, useState, type FormEvent } from "react";
import { ApiError, api } from "@/lib/api";
import { num, soles } from "@/lib/format";
import { PLAN_COPY, type Plan } from "@/lib/site";
import { Check } from "./chrome";

/**
 * WEB-12 (contratación en 3 pasos) y ACC-04 (registro en 3 pasos).
 * Contratar crea la agencia de verdad en periodo de prueba y deja una solicitud para el equipo comercial, que coordina el pago
 * y el comprobante. Aquí no se cobra ni se simula un cobro, y no se pide ningún dato de tarjeta.
 */
export function Signup({ plans, mode }: { plans: Plan[]; mode: "buy" | "register" }) {
  const [step, setStep] = useState(1);
  const [plan, setPlan] = useState(plans.find((p) => p.is_featured)?.code ?? plans[0]?.code ?? "agencia");
  const [coupon, setCoupon] = useState("");
  const [applied, setApplied] = useState<null | { code: string; percent_off: number; months: number }>(null);
  const [f, setF] = useState({ agency: "", name: "", email: "", phone: "", password: "", terms: false });
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  const [done, setDone] = useState(false);
  useEffect(() => { const p = new URLSearchParams(window.location.search).get("plan"); if (p && plans.some((x) => x.code === p)) setPlan(p); }, [plans]);
  const sel = plans.find((p) => p.code === plan);
  const price = Number(sel?.price_monthly ?? 0);
  const off = applied ? Math.round(price * applied.percent_off) / 100 : 0;
  const sub = price - off;
  const labels = mode === "buy" ? ["Plan", "Tus datos", "Confirmar"] : ["Plan", "Tu agencia", "Tu cuenta"];

  async function applyCoupon() {
    setError("");
    try { setApplied(await api("/public/coupon", { body: { code: coupon.trim() } })); }
    catch (e) { setApplied(null); setError(e instanceof ApiError ? e.message : "No pudimos validar el cupón."); }
  }

  async function next(e: FormEvent) {
    e.preventDefault();
    setError("");
    if (step === 2) {
      if (f.agency.trim().length < 2) return setError("Escribe el nombre de tu agencia.");
      if (mode === "buy") {
        if (f.name.trim().length < 2) return setError("Escribe tu nombre.");
        if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(f.email.trim())) return setError("Escribe un correo válido");
      }
    }
    if (step < 3) return setStep(step + 1);
    if (mode === "register") {
      if (f.name.trim().length < 2) return setError("Escribe tu nombre.");
      if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(f.email.trim())) return setError("Escribe un correo válido");
    }
    if (f.password.length < 10) return setError("La contraseña debe tener al menos 10 caracteres, con letras y números.");
    if (!f.terms) return setError("Debes aceptar los términos y la política de privacidad.");
    setBusy(true);
    try {
      await api("/auth/register", { body: { agency: f.agency.trim(), name: f.name.trim(), email: f.email.trim(), password: f.password, plan, accept_terms: true, ...(mode === "buy" ? { contract: true, phone: f.phone.trim() || null, coupon: applied?.code ?? null } : {}) } });
      setDone(true);
    } catch (err) {
      const a = err instanceof ApiError ? err : null;
      setError(a?.errors ? Object.values(a.errors)[0]![0]! : a?.message ?? "Ocurrió un error.");
    } finally { setBusy(false); }
  }

  if (done) {
    return (
      <div className="buy-wrap"><section className="panel buy-main" role="status">
        <h2>¡Tu agencia está creada!</h2>
        <p>Te enviamos un correo a <b>{f.email}</b> para confirmar tu cuenta. Tu agencia empieza en periodo de prueba de 14 días con el plan {sel?.name}.</p>
        {mode === "buy" && <p className="notice info">Recibimos tu solicitud de contratación del plan {sel?.name}. Nuestro equipo te escribirá para coordinar el pago y el comprobante. Hoy no se hizo ningún cobro.</p>}
        <Link className="btn primary" href="/ingresar">Ingresar</Link>
      </section></div>
    );
  }

  const account = (
    <>
      <div className="field"><label htmlFor="by-name">Tu nombre y apellido</label><input className="input" id="by-name" value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} autoComplete="name" /></div>
      <div className="field"><label htmlFor="by-email">Correo de trabajo</label><input className="input" id="by-email" type="email" value={f.email} onChange={(e) => setF({ ...f, email: e.target.value })} autoComplete="email" /></div>
    </>
  );
  const secret = (
    <>
      <div className="field"><label htmlFor="by-pass">Crea tu contraseña</label><input className="input" id="by-pass" type="password" value={f.password} onChange={(e) => setF({ ...f, password: e.target.value })} autoComplete="new-password" aria-describedby="by-pass-h" /><small className="fhint" id="by-pass-h">Mínimo 10 caracteres, con letras y números.</small></div>
      <label className="check"><input type="checkbox" checked={f.terms} onChange={(e) => setF({ ...f, terms: e.target.checked })} /> <span>Acepto los <Link href="/legal/terminos" target="_blank">Términos y condiciones</Link> y la <Link href="/legal/privacidad" target="_blank">Política de privacidad</Link>.</span></label>
    </>
  );

  return (
    <div className="buy-wrap">
      <section className="panel buy-main">
        <ol className="steps">{labels.map((l, i) => <li key={l} className={step === i + 1 ? "cur" : step > i + 1 ? "done" : ""} aria-current={step === i + 1 ? "step" : undefined}><span>{i + 1}</span>{l}</li>)}</ol>
        <form onSubmit={next} noValidate>
          {step === 1 && (
            <>
              <h2>Elige tu plan</h2>
              <div className="plan-pick">
                {plans.map((p) => (
                  <button type="button" key={p.code} className="plan-opt" aria-pressed={plan === p.code} onClick={() => setPlan(p.code)}>
                    <b>{p.name}</b><span className="pp-price num">S/ {num(p.price_monthly)}<small>/mes</small></span><small>{p.included_brands} marcas · {p.max_users === null ? "Usuarios ilimitados" : p.max_users + " usuarios"}</small>
                  </button>
                ))}
              </div>
              {mode === "buy" && (
                <div className="field" style={{ marginTop: 14 }}>
                  <label htmlFor="by-cup">Cupón de descuento</label>
                  <div className="row-actions"><input className="input" id="by-cup" value={coupon} onChange={(e) => setCoupon(e.target.value.toUpperCase())} style={{ maxWidth: 220 }} /><button className="btn" type="button" onClick={applyCoupon} disabled={coupon.trim().length < 4}>Aplicar</button></div>
                  {applied && <small className="fhint" role="status">Cupón {applied.code}: {applied.percent_off} % de descuento por {applied.months} {applied.months === 1 ? "mes" : "meses"}.</small>}
                </div>
              )}
            </>
          )}
          {step === 2 && (
            <>
              <h2>{mode === "buy" ? "Tus datos" : "Tu agencia"}</h2>
              <div className="field"><label htmlFor="by-agency">Nombre de tu agencia</label><input className="input" id="by-agency" value={f.agency} onChange={(e) => setF({ ...f, agency: e.target.value })} autoComplete="organization" /></div>
              {mode === "buy" && account}
              {mode === "buy" && <div className="field"><label htmlFor="by-phone">Teléfono o WhatsApp (opcional)</label><input className="input" id="by-phone" type="tel" value={f.phone} onChange={(e) => setF({ ...f, phone: e.target.value })} autoComplete="tel" /></div>}
            </>
          )}
          {step === 3 && (
            <>
              <h2>{mode === "buy" ? "Confirma tu contratación" : "Tu cuenta"}</h2>
              {mode === "buy" ? (
                <div className="notice info" role="note"><div><b>Empiezas hoy, pagas después</b><p style={{ margin: "6px 0 0" }}>Tu agencia se crea ahora con 14 días de prueba. Con esta solicitud nuestro equipo te contacta para coordinar el pago y el comprobante antes de que termine la prueba. <b>Hoy no se cobra nada.</b></p></div></div>
              ) : account}
              {secret}
            </>
          )}
          <p className="form-err" role="alert" hidden={!error}>{error}</p>
          <div className="auth-actions">
            {step === 1 ? <Link className="btn" href="/precios">Volver a los planes</Link> : <button className="btn" type="button" onClick={() => { setError(""); setStep(step - 1); }}>Atrás</button>}
            <button className="btn primary grow" type="submit" disabled={busy}>{step < 3 ? "Continuar" : busy ? "Creando…" : mode === "buy" ? "Contratar y crear mi agencia" : "Crear mi agencia"}</button>
          </div>
        </form>
      </section>
      <aside className="buy-sum" aria-label="Resumen">
        <h3>Resumen</h3>
        <div className="bs-row"><span>Plan {sel?.name} · mensual</span><b className="num">{soles(price)}</b></div>
        {applied && <div className="bs-row"><span>Cupón {applied.code}</span><b className="num">− {soles(off)}</b></div>}
        <div className="bs-row"><span>Subtotal</span><b className="num">{soles(sub)}</b></div>
        <div className="bs-row"><span>IGV (18 %)</span><b className="num">{soles(sub * 0.18)}</b></div>
        <div className="bs-row total"><span>Total mensual</span><b className="num">{soles(sub * 1.18)}</b></div>
        <p className="fhint">Hoy no se cobra nada: empiezas con 14 días de prueba.</p>
        <ul className="bs-inc">{(PLAN_COPY[plan]?.ventajas ?? []).map((v) => <li key={v}><Check />{v}</li>)}</ul>
      </aside>
    </div>
  );
}
