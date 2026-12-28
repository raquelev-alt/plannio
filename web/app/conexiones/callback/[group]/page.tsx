"use client";

import Link from "next/link";
import { useEffect, useRef, useState } from "react";
import { AuthFrame } from "@/components/auth-frame";
import { AccountPicker } from "@/components/connect";
import { ApiError, api } from "@/lib/api";
import { clearTrip, readTrip, type Exchange, type Trip } from "@/lib/connections";

type Step = { at: "working" } | { at: "pick"; data: Exchange } | { at: "failed"; message: string; code?: string };
const base = (t: Trip | null) => (t?.mode === "link" ? `/public/connect/${t.token}` : "/connections");

// Regreso de la pantalla oficial de autorización (Meta, Google, TikTok o LinkedIn). El `state` lo valida la API: sirve una sola vez y solo a quien empezó.
export default function Callback() {
  const [step, setStep] = useState<Step>({ at: "working" });
  const [trip, setTrip] = useState<Trip | null>(null);
  const [busy, setBusy] = useState(false);
  const once = useRef(false);
  const back = trip?.mode === "link" ? `/conectar/${trip.token}` : "/app/conexiones" + (trip?.brand ? `?marca=${trip.brand}` : "");

  useEffect(() => {
    if (once.current) return;
    once.current = true;
    const q = new URLSearchParams(window.location.search), t = readTrip();
    setTrip(t);
    // El código de autorización no debe quedar en la barra ni en el historial.
    window.history.replaceState(null, "", window.location.pathname);
    const denied = q.get("error") ?? q.get("error_code"), state = q.get("state"), code = q.get("code");
    if (denied) { setStep({ at: "failed", message: /denied|cancel/i.test(denied + (q.get("error_reason") ?? "")) ? "Cancelaste el permiso en la red, así que no se conectó ninguna cuenta." : `La red rechazó la autorización. Detalle: ${q.get("error_description") ?? q.get("error_message") ?? denied}` }); return; }
    if (!state || !code) { setStep({ at: "failed", message: "La red no devolvió la autorización completa. Vuelve a intentarlo." }); return; }
    api<Exchange>(base(t) + "/complete", { body: { state, code } }).then((data) => setStep({ at: "pick", data })).catch((e) => setStep({ at: "failed", message: e instanceof ApiError ? (e.status === 401 ? "Tu sesión terminó mientras autorizabas. Ingresa y vuelve a conectar la cuenta." : e.message) : "Ocurrió un error." }));
  }, []);

  async function save(data: Exchange, accounts: string[]) {
    setBusy(true);
    try {
      const r = await api<{ connected: number | unknown[] }>(base(trip) + "/select", { body: { pending: data.pending, accounts } });
      const n = Array.isArray(r.connected) ? r.connected.length : r.connected;
      clearTrip();
      // Recarga completa: la pantalla de destino vuelve a pedir el estado real a la API.
      window.location.replace(trip?.mode === "link" ? `/conectar/${trip.token}?listo=${n}` : `/app/conexiones?marca=${data.brand_id}&listo=${n}`);
    } catch (e) { setBusy(false); setStep({ at: "failed", message: e instanceof ApiError ? e.message : "Ocurrió un error." }); }
  }

  if (step.at === "working") return <AuthFrame title="Confirmando el permiso"><p className="muted" role="status">Estamos pidiendo a la red la lista de tus cuentas.</p></AuthFrame>;
  if (step.at === "failed") return <AuthFrame title="No se conectó la cuenta"><p className="notice bad" role="alert">{step.message}</p><Link className="btn primary block" href={back}>Volver a intentarlo</Link></AuthFrame>;
  return <AuthFrame title="Elige las cuentas" text="La red confirmó el permiso. Marca las que usará esta marca."><AccountPicker data={step.data} busy={busy} onSave={(k) => void save(step.data, k)} onCancel={() => { clearTrip(); window.location.replace(back); }} /></AuthFrame>;
}
