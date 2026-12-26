"use client";

import { createContext, useCallback, useContext, useEffect, useId, useRef, useState, type ReactNode, type RefObject } from "react";
import { ApiError, api } from "@/lib/api";
import { STATUS, PLATFORM } from "@/lib/format";
import { NetLogo, hasLogo } from "./net-logo";

const PATHS: Record<string, string> = {
  check: "M20 6 9 17l-5-5", plus: "M12 5v14M5 12h14", x: "M18 6 6 18M6 6l12 12", grid: "M3 3h7v7H3zM14 3h7v7h-7zM14 14h7v7h-7zM3 14h7v7H3z",
  left: "M15 18l-6-6 6-6", right: "M9 18l6-6-6-6", target: "M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 18a6 6 0 1 0 0-12 6 6 0 0 0 0 12ZM12 14a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z",
  flag: "M4 22V4M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1", trophy: "M8 21h8M12 17v4M7 4h10v5a5 5 0 0 1-10 0ZM7 6H4v2a3 3 0 0 0 3 3M17 6h3v2a3 3 0 0 1-3 3", hash: "M4 9h16M4 15h16M10 3 8 21M16 3l-2 18",
  cal: "M3 6a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zM16 2v4M8 2v4M3 10h18", edit: "M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z",
  users: "M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75",
  store: "M3 9l1-5h16l1 5M4 9v11h16V9M9 20v-6h6v6", image: "M3 5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zM8.5 10a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3M21 15l-5-5L5 21",
  trash: "M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6M10 11v6M14 11v6", copy: "M9 9h11a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-9a2 2 0 0 1-2-2zM5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1",
  send: "M22 2 11 13M22 2l-7 20-4-9-9-4z", upload: "M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12", clock: "M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20M12 6v6l4 2", play: "M8 5v14l11-7z", pause: "M8 5v14M16 5v14", star: "M12 3l2.8 5.7 6.2.9-4.5 4.4 1.1 6.2L12 17.3l-5.6 2.9 1.1-6.2L3 9.6l6.2-.9z", eye: "M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6", down: "M6 9l6 6 6-6", download: "M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3", smile: "M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20M8 14s1.5 2 4 2 4-2 4-2M9 9h.01M15 9h.01", phone: "M7 2h10a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2M11 18h2", screen: "M4 4h16a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2M8 21h8M12 17v4", print: "M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v8H6z", repeat: "M17 2l4 4-4 4M3 11v-1a4 4 0 0 1 4-4h14M7 22l-4-4 4-4M21 13v1a4 4 0 0 1-4 4H3",
  filter: "M3 5h18M6 12h12M10 19h4", undo: "M3 7v6h6M3 13a9 9 0 1 0 3-7.7L3 8",
  refresh: "M3 12a9 9 0 0 1 15-6.7L21 8M21 3v5h-5M21 12a9 9 0 0 1-15 6.7L3 16M3 21v-5h5", plug: "M9 2v6M15 2v6M6 8h12v4a6 6 0 0 1-12 0zM12 18v4",
  shield: "M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10", gear: "M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3h0a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8v0a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1",
  card: "M2 7a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2zM2 10h20", file: "M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M16 13H8M16 17H8",
  bell: "M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.9 1.9 0 0 0 3.4 0", search: "M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16M21 21l-4.3-4.3",
  spark: "M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9ZM19 3v4M21 5h-4", book: "M4 19.5A2.5 2.5 0 0 1 6.5 17H20V2H6.5A2.5 2.5 0 0 0 4 4.5zM4 19.5A2.5 2.5 0 0 0 6.5 22H20v-5",
  link: "M10 13a5 5 0 0 0 7 0l3-3a5 5 0 0 0-7-7l-1 1M14 11a5 5 0 0 0-7 0l-3 3a5 5 0 0 0 7 7l1-1", task: "M9 11l3 3L22 4M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11",
  chat: "M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z", chart: "M3 3v18h18M7 14l4-4 4 4 5-6", out: "M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9",
  alert: "M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0M12 9v4M12 17h.01", lock: "M5 11h14v10H5zM7 11V7a5 5 0 0 1 10 0v4", tag: "M20.6 13.4 12 22l-9-9V3h10z M7.5 7.5h.01",
  megaphone: "M3 11v2a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1M15 8a5 5 0 0 1 0 8", globe: "M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20M2 12h20M12 2a15 15 0 0 1 0 20M12 2a15 15 0 0 0 0 20", inbox: "M22 12h-6l-2 3h-4l-2-3H2M5.5 5.1 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.5-6.9A2 2 0 0 0 16.8 4H7.2a2 2 0 0 0-1.7 1.1",
};

export function Icon({ name, size = 18 }: { name: string; size?: number }) {
  return (
    <svg className="ic" width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d={PATHS[name] ?? PATHS.grid} />
    </svg>
  );
}

export function Pill({ status, label }: { status: string; label?: string }) {
  const [text, tone] = STATUS[status] ?? [label ?? status, "neutral"];
  return (
    <span className={`pill ${tone}`}>
      <span className="dot" />
      {label ?? text}
    </span>
  );
}

export function Plat({ code, small }: { code: string; small?: boolean }) {
  const [abbr, color, name] = PLATFORM[code] ?? [code.slice(0, 2).toUpperCase(), "#475569", code];
  if (hasLogo(code)) {
    return <span className={"plat plat-logo" + (small ? " sm" : "")} title={name}><NetLogo code={code} size={small ? 16 : 20} /><span className="sr-only">{name}</span></span>;
  }
  return (
    <span className={"plat" + (small ? " sm" : "")} style={{ background: color }} title={name}>
      <span aria-hidden="true">{abbr}</span>
      <span className="sr-only">{name}</span>
    </span>
  );
}

/** Marca visible de modo de prueba: nada simulado se presenta como real. */
export function DemoFlag({ children = "DEMO · datos de prueba" }: { children?: ReactNode }) {
  return <span className="demo-flag">{children}</span>;
}
export function BlockedFlag({ children = "Bloqueado" }: { children?: ReactNode }) {
  return <span className="blocked-flag">{children}</span>;
}

// ---- Estados de cada pantalla: carga (esqueleto), vacío y error con «Reintentar» (CAL-01) ------------------
export function Skeleton() {
  return (
    <div aria-busy="true" aria-label="Cargando" role="status">
      <div className="sk" style={{ height: 38, width: "42%", marginBottom: 10 }} />
      <div className="sk" style={{ height: 16, width: "60%", marginBottom: 28 }} />
      <div className="sk-row">{[1, 2, 3, 4].map((i) => <div key={i} className="sk" style={{ height: 96 }} />)}</div>
      <div className="sk" style={{ height: 220 }} />
    </div>
  );
}

export function Empty({ title, text, action }: { title: string; text: string; action?: ReactNode }) {
  return (
    <div className="empty">
      <svg viewBox="0 0 120 100" width="120" height="100" aria-hidden="true">
        <rect x="18" y="20" width="84" height="60" rx="10" fill="#EEF1FF" stroke="#3B5BFD" strokeWidth="2" />
        <path d="M34 42h52M34 54h34" stroke="#3B5BFD" strokeWidth="4" strokeLinecap="round" />
      </svg>
      <h3>{title}</h3>
      <p>{text}</p>
      {action}
    </div>
  );
}

export function ErrorState({ message, onRetry }: { message: string; onRetry?: () => void }) {
  return (
    <div className="empty" role="alert">
      <svg viewBox="0 0 120 100" width="120" height="100" aria-hidden="true">
        <circle cx="60" cy="50" r="34" fill="#FEF2F2" stroke="#EF4444" strokeWidth="2" />
        <path d="M60 34v20M60 64h.01" stroke="#EF4444" strokeWidth="5" strokeLinecap="round" />
      </svg>
      <h3>No pudimos cargar esta información</h3>
      <p>{message}</p>
      {onRetry && <button className="btn primary" onClick={onRetry}>Reintentar</button>}
    </div>
  );
}

export function NoPermission() {
  return (
    <div className="empty" role="alert">
      <span className="err-ic"><Icon name="lock" size={28} /></span>
      <h3>No tienes permiso para ver esto</h3>
      <p>Tu rol no incluye esta sección. Si la necesitas, pídesela a la persona que administra tu cuenta.</p>
    </div>
  );
}

/** Carga de datos con los tres estados. El 403 se muestra como «sin permiso», no como error. */
/** `from` dice de qué dirección son los datos: al cambiar de dirección se siguen viendo los anteriores hasta que llegan los nuevos. */
export function useApi<T>(path: string | null) {
  const [state, setState] = useState<{ data?: T; error?: ApiError; loading: boolean; from?: string }>({ loading: path !== null });
  const [tick, setTick] = useState(0);
  useEffect(() => {
    if (path === null) return;
    let alive = true;
    setState((s) => ({ ...s, loading: true, error: undefined }));
    api<T>(path)
      .then((data) => alive && setState({ data, loading: false, from: path }))
      .catch((e) => alive && setState({ error: e instanceof ApiError ? e : new ApiError(0, "Ocurrió un error."), loading: false }));
    return () => { alive = false; };
  }, [path, tick]);
  const reload = useCallback(() => setTick((t) => t + 1), []);
  return { ...state, reload };
}

export function Load<T>({ q, children, empty }: { q: ReturnType<typeof useApi<T>>; children: (data: T) => ReactNode; empty?: (data: T) => ReactNode | null }) {
  if (q.loading && !q.data) return <Skeleton />;
  if (q.error) return q.error.status === 403 ? <NoPermission /> : <ErrorState message={q.error.message} onRetry={q.reload} />;
  if (!q.data) return null;
  const e = empty?.(q.data);
  return <>{e ?? children(q.data)}</>;
}

// ---- Ventanas (modal y panel lateral) con foco atrapado y cierre con Escape (CAL-03) -----------------------
// Puede haber una sobre otra (confirmar encima del panel): solo la de arriba responde al teclado.
const stack: symbol[] = [];
export function useDialog(ref: RefObject<HTMLElement | null>, onClose: () => void) {
  const close = useRef(onClose);
  useEffect(() => { close.current = onClose; });
  useEffect(() => {
    const me = Symbol("dialog");
    stack.push(me);
    const prev = document.activeElement as HTMLElement | null;
    const box = ref.current!;
    const focusables = () => Array.from(box.querySelectorAll<HTMLElement>('a[href],button:not([disabled]),input:not([disabled]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])')).filter((el) => el.offsetParent !== null);
    (focusables().find((el) => !el.hasAttribute("data-close")) ?? focusables()[0])?.focus();
    const onKey = (e: KeyboardEvent) => {
      if (stack[stack.length - 1] !== me) return;
      if (e.key === "Escape") { e.preventDefault(); e.stopImmediatePropagation(); close.current(); }
      if (e.key === "Tab") {
        const f = focusables();
        if (f.length === 0) return;
        const first = f[0]!, last = f[f.length - 1]!, inside = box.contains(document.activeElement);
        if (e.shiftKey && (document.activeElement === first || !inside)) { e.preventDefault(); last.focus(); }
        else if (!e.shiftKey && (document.activeElement === last || !inside)) { e.preventDefault(); first.focus(); }
      }
    };
    document.addEventListener("keydown", onKey);
    return () => { document.removeEventListener("keydown", onKey); stack.splice(stack.indexOf(me), 1); prev?.focus(); };
  }, [ref]);
}

export function Modal({ title, onClose, children, wide }: { title: string; onClose: () => void; children: ReactNode; wide?: boolean }) {
  const ref = useRef<HTMLDivElement>(null);
  const id = useId();
  useDialog(ref, onClose);
  return (
    <div className="scrim" onMouseDown={(e) => e.target === e.currentTarget && onClose()}>
      <div className="modal" role="dialog" aria-modal="true" aria-labelledby={id} ref={ref} style={wide ? { width: "min(760px,100%)" } : undefined}>
        <div style={{ display: "flex", alignItems: "center", gap: 8 }}>
          <h2 id={id} className="grow" style={{ margin: 0, fontSize: 20 }}>{title}</h2>
          <button className="iconbtn" data-close onClick={onClose} aria-label="Cerrar"><Icon name="x" /></button>
        </div>
        {children}
      </div>
    </div>
  );
}

// ---- Avisos con «Deshacer» ----------------------------------------------------------------------------------
type ToastOpts = { undo?: () => void; undoLabel?: string; bad?: boolean };
type Toast = { id: number; text: string } & ToastOpts;
const ToastCtx = createContext<(text: string, opts?: ToastOpts) => void>(() => {});
export const useToast = () => useContext(ToastCtx);

export function ToastProvider({ children }: { children: ReactNode }) {
  const [toast, setToast] = useState<Toast | null>(null);
  const push = useCallback((text: string, opts?: ToastOpts) => {
    const id = Date.now();
    setToast({ id, text, ...opts });
    setTimeout(() => setToast((t) => (t?.id === id ? null : t)), opts?.undo ? 7000 : 3500);
  }, []);
  return (
    <ToastCtx.Provider value={push}>
      {children}
      <div aria-live="polite" role="status">
        {toast && (
          <div className="toast toast-undo" style={toast.bad ? { background: "#B91C1C" } : undefined}>
            <span>{toast.text}</span>
            {toast.undo && <button className="btn small" onClick={() => { const fn = toast.undo!; setToast(null); fn(); }}>{toast.undoLabel ?? "Deshacer"}</button>}
          </div>
        )}
      </div>
    </ToastCtx.Provider>
  );
}

/** Confirmación antes de una acción que quita algo del calendario o la publica. */
export function Confirm({ title, text, action, danger, busy, onConfirm, onClose }: { title: string; text: string; action: string; danger?: boolean; busy?: boolean; onConfirm: () => void; onClose: () => void }) {
  return (
    <Modal title={title} onClose={onClose}>
      <p className="muted" style={{ margin: 0 }}>{text}</p>
      <div className="actions"><button className="btn" onClick={onClose}>Volver</button><button className={"btn " + (danger ? "danger" : "primary")} disabled={busy} onClick={onConfirm}>{action}</button></div>
    </Modal>
  );
}

export function Field({ label, error, hint, children, id }: { label: string; error?: string; hint?: string; id: string; children: ReactNode }) {
  return (
    <div className="field">
      <label htmlFor={id}>{label}</label>
      {children}
      {hint && !error && <small className="fhint" id={id + "-hint"}>{hint}</small>}
      {error && <p className="ferr" id={id + "-err"} role="alert">{error}</p>}
    </div>
  );
}

/** Ejecuta una acción de la API mostrando el resultado; devuelve true si salió bien. */
export function useAction() {
  const toast = useToast();
  const [busy, setBusy] = useState(false);
  const run = useCallback(async (fn: () => Promise<unknown>, ok?: string, undo?: () => void): Promise<boolean> => {
    setBusy(true);
    try { await fn(); if (ok) toast(ok, { undo }); return true; }
    catch (e) { toast(e instanceof ApiError ? e.message : "Ocurrió un error. Inténtalo de nuevo.", { bad: true }); return false; }
    finally { setBusy(false); }
  }, [toast]);
  return { run, busy };
}
