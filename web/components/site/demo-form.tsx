"use client";

import Link from "next/link";
import { useEffect, useMemo, useState, type FormEvent } from "react";
import { ApiError, api } from "@/lib/api";
import { dateTime, dayKey, time } from "@/lib/format";
import { Icon } from "@/components/ui";
import { Check } from "./chrome";

type Slot = { start: string; end: string };

// WEB-05 y MKT-02 · Agendar una demostración con horarios reales de los asesores, o escribir a ventas.
export function DemoSection() {
  const [tab, setTab] = useState<"demo" | "contact">("demo");
  const [slots, setSlots] = useState<Slot[] | null>(null);
  const [slotsError, setSlotsError] = useState(false);
  const [day, setDay] = useState("");
  const [start, setStart] = useState("");
  const [f, setF] = useState({ name: "", company: "", email: "", phone: "", brands_range: "", message: "", privacy: false, marketing: false, website: "" });
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  const [done, setDone] = useState<null | { code: string; start?: string }>(null);

  const loadSlots = () => {
    setSlotsError(false);
    api<{ data: Slot[] }>("/public/demo-slots").then((r) => { setSlots(r.data); setDay((d) => d || (r.data[0] ? dayKey(r.data[0].start) : "")); }).catch(() => setSlotsError(true));
  };
  useEffect(loadSlots, []);

  const days = useMemo(() => {
    const m = new Map<string, Slot[]>();
    (slots ?? []).forEach((s) => { const k = dayKey(s.start); m.set(k, [...(m.get(k) ?? []), s]); });
    return Array.from(m.entries()).slice(0, 5);
  }, [slots]);

  const set = (k: keyof typeof f) => (e: { target: { value: string } }) => setF((v) => ({ ...v, [k]: e.target.value }));

  async function submit(e: FormEvent) {
    e.preventDefault();
    const er: Record<string, string> = {};
    if (f.name.trim().length < 2) er.name = "Escribe tu nombre.";
    if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(f.email.trim())) er.email = "Escribe un correo válido";
    if (tab === "demo" && !start) er.start = "Elige un día y una hora.";
    if (tab === "contact" && f.message.trim().length < 5) er.message = "Cuéntanos en qué te ayudamos.";
    if (!f.privacy) er.privacy = "Debes aceptar la política de privacidad.";
    setErrors(er);
    if (Object.keys(er).length) { document.getElementById("dm-" + Object.keys(er)[0])?.focus(); return; }
    setBusy(true);
    const utm = new URLSearchParams(window.location.search);
    const base = { name: f.name.trim(), company: f.company.trim() || null, email: f.email.trim(), phone: f.phone.trim() || null, brands_range: f.brands_range || null, privacy: true, marketing_opt_in: f.marketing, ...(f.website ? { website: f.website } : {}) };
    try {
      if (tab === "demo") {
        const r = await api<{ code: string; start: string }>("/public/demo-bookings", { body: { ...base, start } });
        setDone({ code: r.code, start: r.start });
      } else {
        const r = await api<{ code: string }>("/public/leads", { body: { ...base, kind: "contact", message: f.message.trim(), utm_source: utm.get("utm_source"), utm_campaign: utm.get("utm_campaign"), landing_page: window.location.pathname } });
        setDone({ code: r.code });
      }
    } catch (err) {
      const a = err instanceof ApiError ? err : null;
      setErrors({ form: a?.message ?? "Ocurrió un error. Inténtalo de nuevo.", ...(a?.errors ? Object.fromEntries(Object.entries(a.errors).map(([k, v]) => [k, v[0]!])) : {}) });
      if (a?.status === 422 && tab === "demo") loadSlots();
    } finally { setBusy(false); }
  }

  return (
    <section className="pub-sec" id="pub-demo">
      <div className="demo-wrap">
        <div className="demo-side">
          <span className="k-chip">Asesoría dedicada</span>
          <h2>Te mostramos Plannio con tus propias marcas</h2>
          <p>Un asesor te enseña el producto en 30 minutos por videollamada. Sin presentaciones teóricas: directo al grano y sobre tus necesidades.</p>
          <ul className="hero-ok col"><li><Check />Sin costo ni compromiso</li><li><Check />Horarios reales de nuestros asesores (hora de Lima)</li><li><Check />Confirmación al instante en pantalla</li></ul>
        </div>
        <div className="demo-card panel">
          {done ? (
            <div className="dm-done" role="status">
              <span className="err-ic" aria-hidden="true"><Icon name="check" size={28} /></span>
              <h3>{done.start ? "¡Demostración agendada!" : "¡Mensaje recibido!"}</h3>
              {done.start ? <p>Te esperamos el <b>{dateTime(done.start)}</b> (hora de Lima). Código de tu cita: <b className="num">{done.code}</b>.</p> : <p>Un asesor te escribirá al correo que dejaste. Código de tu solicitud: <b className="num">{done.code}</b>.</p>}
              {done.start && <p className="fhint">Un asesor te enviará el enlace de la videollamada al correo que indicaste.</p>}
              <button className="btn" onClick={() => { setDone(null); setStart(""); loadSlots(); }}>Hacer otra solicitud</button>
            </div>
          ) : (
            <>
              <div className="dm-tabs" role="tablist" aria-label="Tipo de solicitud">
                <button role="tab" id="dt-demo" aria-selected={tab === "demo"} aria-controls="dm-panel" onClick={() => setTab("demo")}><Icon name="cal" />Agendar demostración</button>
                <button role="tab" id="dt-contacto" aria-selected={tab === "contact"} aria-controls="dm-panel" onClick={() => setTab("contact")}><Icon name="chat" />Escribir a ventas</button>
              </div>
              <form className="dm-form" id="dm-panel" role="tabpanel" aria-labelledby={tab === "demo" ? "dt-demo" : "dt-contacto"} onSubmit={submit} noValidate>
                {tab === "demo" && (
                  <fieldset className="slots">
                    <legend>Elige día y hora <small className="faint">(hora de Lima · 30 minutos por videollamada)</small></legend>
                    {slotsError ? <p className="notice bad" role="alert">No pudimos cargar los horarios. <button type="button" className="btn small" onClick={loadSlots}>Reintentar</button></p>
                      : slots === null ? <div className="sk" style={{ height: 96 }} role="status" aria-label="Cargando horarios" />
                      : days.length === 0 ? <p className="notice">No hay horarios libres en los próximos días. Escríbenos por «Escribir a ventas» y coordinamos.</p> : (
                        <>
                          <div className="sd-row" role="group" aria-label="Día">
                            {days.map(([k, list]) => {
                              const d = new Date(list[0]!.start);
                              return <button type="button" key={k} aria-pressed={day === k} onClick={() => { setDay(k); setStart(""); }}><small>{new Intl.DateTimeFormat("es-PE", { weekday: "short", timeZone: "America/Lima" }).format(d).replace(".", "")}</small><b>{new Intl.DateTimeFormat("es-PE", { day: "numeric", timeZone: "America/Lima" }).format(d)}</b><em>{list.length} libres</em></button>;
                            })}
                          </div>
                          <div className="ss-row" role="group" aria-label="Hora" id="dm-start" tabIndex={-1}>
                            {(days.find(([k]) => k === day)?.[1] ?? []).map((s) => <button type="button" key={s.start} aria-pressed={start === s.start} onClick={() => setStart(s.start)}>{time(s.start)}</button>)}
                          </div>
                        </>
                      )}
                    {errors.start && <p className="ferr" role="alert">{errors.start}</p>}
                  </fieldset>
                )}
                <div className="grid cols-2" style={{ gap: 12 }}>
                  <div className="field"><label htmlFor="dm-name">Nombre y apellido</label><input className="input" id="dm-name" value={f.name} onChange={set("name")} autoComplete="name" aria-invalid={!!errors.name} />{errors.name && <p className="ferr" role="alert">{errors.name}</p>}</div>
                  <div className="field"><label htmlFor="dm-company">Agencia o empresa</label><input className="input" id="dm-company" value={f.company} onChange={set("company")} autoComplete="organization" /></div>
                  <div className="field"><label htmlFor="dm-email">Correo</label><input className="input" id="dm-email" type="email" value={f.email} onChange={set("email")} autoComplete="email" aria-invalid={!!errors.email} />{errors.email && <p className="ferr" role="alert">{errors.email}</p>}</div>
                  <div className="field"><label htmlFor="dm-phone">Celular (opcional)</label><input className="input" id="dm-phone" type="tel" value={f.phone} onChange={set("phone")} autoComplete="tel" /></div>
                </div>
                <div className="field"><label htmlFor="dm-brands">¿Cuántas marcas gestionas?</label><select className="select" id="dm-brands" value={f.brands_range} onChange={set("brands_range")}><option value="">Elige una opción</option><option value="1-3">1 a 3</option><option value="4-10">4 a 10</option><option value="11-25">11 a 25</option><option value="26+">Más de 25</option></select></div>
                {tab === "contact" && <div className="field"><label htmlFor="dm-message">Mensaje</label><textarea className="input" id="dm-message" rows={3} value={f.message} onChange={set("message")} aria-invalid={!!errors.message} />{errors.message && <p className="ferr" role="alert">{errors.message}</p>}</div>}
                {/* Campo trampa para robots: oculto a personas y lectores de pantalla */}
                <div style={{ position: "absolute", left: -9999 }} aria-hidden="true"><label>No completar<input tabIndex={-1} autoComplete="off" value={f.website} onChange={set("website")} /></label></div>
                <label className="check"><input type="checkbox" id="dm-privacy" checked={f.privacy} onChange={(e) => setF((v) => ({ ...v, privacy: e.target.checked }))} /> <span>Acepto la <Link href="/legal/privacidad" target="_blank">Política de privacidad</Link>.</span></label>
                {errors.privacy && <p className="ferr" role="alert">{errors.privacy}</p>}
                <label className="check"><input type="checkbox" checked={f.marketing} onChange={(e) => setF((v) => ({ ...v, marketing: e.target.checked }))} /> <span>Quiero recibir novedades de Plannio por correo (opcional).</span></label>
                {errors.form && <p className="form-err" role="alert">{errors.form}</p>}
                <div className="dm-act"><button className="btn primary" type="submit" disabled={busy}>{busy ? "Enviando…" : tab === "demo" ? "Confirmar demostración" : "Enviar mensaje"}</button></div>
              </form>
            </>
          )}
        </div>
      </div>
    </section>
  );
}
