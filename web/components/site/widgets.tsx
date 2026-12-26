"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { useEffect, useRef, useState, type FormEvent } from "react";
import { ApiError, api } from "@/lib/api";
import { Icon, Modal } from "@/components/ui";

const store = {
  get: (k: string) => { try { return localStorage.getItem(k); } catch { return null; } },
  set: (k: string, v: string) => { try { localStorage.setItem(k, v); } catch { /* sin almacenamiento */ } },
};

// WEB-14 · Aviso y preferencias de cookies. Por defecto solo las necesarias; la elección se registra de forma anónima.
export function CookieBanner() {
  const [open, setOpen] = useState(false);
  const [config, setConfig] = useState(false);
  const [measure, setMeasure] = useState(false);
  useEffect(() => {
    const ask = new URLSearchParams(window.location.search).get("cookies") === "1";
    if (ask) setConfig(true);
    setOpen(ask || !store.get("pln_cookies"));
    const reopen = () => { setConfig(true); setOpen(true); };
    window.addEventListener("plannio:cookies", reopen);
    return () => window.removeEventListener("plannio:cookies", reopen);
  }, []);
  function save(cats: string[]) {
    let anon = store.get("pln_anon");
    if (!anon) { anon = crypto.randomUUID(); store.set("pln_anon", anon); }
    store.set("pln_cookies", cats.join(","));
    setOpen(false);
    setConfig(false);
    void api("/public/cookies", { body: { anon_id: anon, categories: cats, policy_version: "0.1" } }).catch(() => {});
  }
  if (!open) return null;
  return (
    <div className="ck" role="region" aria-label="Aviso de cookies">
      {config ? (
        <div className="stack" style={{ gap: 8 }}>
          <label className="check"><input type="checkbox" checked disabled /> Necesarias (siempre activas)</label>
          <label className="check"><input type="checkbox" checked={measure} onChange={(e) => setMeasure(e.target.checked)} /> Medición (visitas anónimas del sitio)</label>
        </div>
      ) : (
        <p>Usamos cookies necesarias para que el sitio funcione y, si lo aceptas, cookies de medición para mejorarlo. <Link href="/legal/cookies">Más información</Link></p>
      )}
      <div className="ck-act">
        {config ? <button className="btn small primary" onClick={() => save(measure ? ["necessary", "measurement"] : ["necessary"])}>Guardar preferencias</button> : (
          <>
            <button className="btn small" onClick={() => save(["necessary"])}>Solo necesarias</button>
            <button className="btn small" onClick={() => setConfig(true)}>Configurar</button>
            <button className="btn small primary" onClick={() => save(["necessary", "measurement"])}>Aceptar todas</button>
          </>
        )}
      </div>
    </div>
  );
}

// CMS-10 · Contador propio de visitas: sin cookies ni datos personales (solo ruta y origen de campaña).
export function PageView() {
  const pathname = usePathname();
  useEffect(() => {
    const p = new URLSearchParams(window.location.search);
    const seen = sessionStorage.getItem("pln_v:" + pathname);
    sessionStorage.setItem("pln_v:" + pathname, "1");
    void api("/public/pageview", { body: { path: pathname, source: (p.get("utm_source") ?? "").replace(/[^A-Za-z0-9._-]/g, "").slice(0, 40), campaign: (p.get("utm_campaign") ?? "").replace(/[^A-Za-z0-9._-]/g, "").slice(0, 60), unique: !seen } }).catch(() => {});
  }, [pathname]);
  return null;
}

// MKT-06 · Boletín con doble confirmación.
export function Newsletter() {
  const [email, setEmail] = useState("");
  const [ok, setOk] = useState(false);
  const [msg, setMsg] = useState<{ text: string; bad?: boolean } | null>(null);
  async function submit(e: FormEvent) {
    e.preventDefault();
    setMsg(null);
    if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email.trim())) { setMsg({ text: "Escribe un correo válido", bad: true }); return; }
    if (!ok) { setMsg({ text: "Marca la casilla para recibir el boletín.", bad: true }); return; }
    try { setMsg({ text: (await api<{ message: string }>("/public/subscribe", { body: { email: email.trim(), consent: true, source: "pie" } })).message }); setEmail(""); }
    catch (err) { setMsg({ text: err instanceof ApiError ? err.message : "Ocurrió un error.", bad: true }); }
  }
  return (
    <section className="nl-band" aria-labelledby="nl-h">
      <div className="nl-in">
        <div><span className="k-mono">Boletín</span><h2 id="nl-h">Ideas para tu agencia, cada 15 días</h2><p>Casos, plantillas y novedades de Plannio. Sin spam: te das de baja con un clic.</p></div>
        <form className="nl-form" onSubmit={submit} noValidate>
          <label className="sr-only" htmlFor="nl-m">Tu correo</label>
          <input className="input" id="nl-m" type="email" placeholder="tu@agencia.pe" autoComplete="email" value={email} onChange={(e) => setEmail(e.target.value)} />
          <button className="btn primary" type="submit">Suscribirme</button>
          <label className="check nl-ok"><input type="checkbox" checked={ok} onChange={(e) => setOk(e.target.checked)} /> <span>Acepto la <Link href="/legal/privacidad">Política de privacidad</Link> y recibir el boletín.</span></label>
          {msg && <p role={msg.bad ? "alert" : "status"} style={{ margin: 0, color: msg.bad ? "#FCA5A5" : "#D5E3FC", fontSize: 13 }}>{msg.text}</p>}
        </form>
      </div>
    </section>
  );
}

// CMS-12 · Chatbot. Responde solo con contenido aprobado (preguntas frecuentes y planes); si no sabe, lo dice y deriva.
export function ChatWidget({ name, greeting }: { name: string; greeting: string }) {
  const [open, setOpen] = useState(false);
  const [msgs, setMsgs] = useState<{ from: "u" | "b"; text: string; source?: string | null; handoff?: boolean }[]>([{ from: "b", text: greeting }]);
  const [text, setText] = useState("");
  const [busy, setBusy] = useState(false);
  const body = useRef<HTMLDivElement>(null);
  useEffect(() => { body.current?.scrollTo(0, body.current.scrollHeight); }, [msgs]);
  async function send(e: FormEvent) {
    e.preventDefault();
    const q = text.trim();
    if (q.length < 2 || busy) return;
    setText("");
    setMsgs((m) => [...m, { from: "u", text: q }]);
    setBusy(true);
    try {
      const r = await api<{ answer: string; source: string | null; handoff: boolean }>("/public/chat", { body: { message: q } });
      setMsgs((m) => [...m, { from: "b", text: r.answer, source: r.source, handoff: r.handoff }]);
    } catch { setMsgs((m) => [...m, { from: "b", text: "No pude responder ahora. Puedes escribirnos por el formulario de contacto.", handoff: true }]); }
    finally { setBusy(false); }
  }
  return (
    <div className="cb" style={{ bottom: 84 }}>
      {open && (
        <div className="cb-panel" id="cb-panel" role="dialog" aria-label={name}>
          <div className="cb-hd"><span className="lg-p sm" aria-hidden="true">P</span><span className="grow"><b>{name}</b><small>Respuestas automáticas a partir de la información publicada</small></span><button className="cb-x" onClick={() => setOpen(false)} aria-label="Cerrar chat"><Icon name="x" size={16} /></button></div>
          <div className="cb-body" ref={body} aria-live="polite">
            {msgs.map((m, i) => (
              <div key={i} style={{ display: "contents" }}>
                <div className={"cb-m " + m.from}>{m.text}{m.source ? <><br /><small>Fuente: {m.source}</small></> : null}</div>
                {m.handoff && <div className="cb-qr"><Link href="/#pub-demo" onClick={() => setOpen(false)}>Agendar una demostración</Link></div>}
              </div>
            ))}
          </div>
          <form className="cb-in" onSubmit={send}>
            <label className="sr-only" htmlFor="cb-q">Tu pregunta</label>
            <input className="input" id="cb-q" value={text} onChange={(e) => setText(e.target.value)} placeholder="Escribe tu pregunta" maxLength={500} autoComplete="off" />
            <button className="btn primary" type="submit" disabled={busy}>Enviar</button>
          </form>
        </div>
      )}
      <button className="cb-launch" aria-expanded={open} aria-label="¿Te ayudo? Abrir el chat de ayuda" onClick={() => setOpen((o) => !o)}><Icon name="chat" size={22} /><span>¿Te ayudo?</span></button>
    </div>
  );
}

// CMS-11 · Ventana de salida: una sola vez por visitante, al llevar el cursor fuera de la página (solo escritorio).
export function ExitPopup({ title, body, button, dismiss }: { title: string; body: string; button: string; dismiss: string }) {
  const [open, setOpen] = useState(false);
  useEffect(() => {
    if (store.get("pln_salida") || window.matchMedia("(max-width: 860px)").matches) return;
    const onLeave = (e: MouseEvent) => {
      if (e.clientY > 0 || e.relatedTarget) return;
      store.set("pln_salida", String(Date.now()));
      setOpen(true);
      document.removeEventListener("mouseout", onLeave);
    };
    const t = setTimeout(() => document.addEventListener("mouseout", onLeave), 8000);
    return () => { clearTimeout(t); document.removeEventListener("mouseout", onLeave); };
  }, []);
  if (!open) return null;
  return (
    <Modal title={title} onClose={() => setOpen(false)}>
      <p>{body}</p>
      <div className="actions"><button className="btn" onClick={() => setOpen(false)}>{dismiss}</button><Link className="btn primary" href="/#pub-demo" onClick={() => setOpen(false)}>{button}</Link></div>
    </Modal>
  );
}
