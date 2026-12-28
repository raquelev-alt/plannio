"use client";

import { useRouter } from "next/navigation";
import { useEffect, useState, useTransition } from "react";

/** Si la API no respondió al armar la página, la vuelve a pedir sola y deja un botón para intentarlo. */
export function PlansRetry() {
  const router = useRouter();
  const [busy, start] = useTransition();
  const [tries, setTries] = useState(0);
  useEffect(() => {
    if (tries >= 5) return;
    const t = setTimeout(() => { setTries((n) => n + 1); start(() => router.refresh()); }, 4000);
    return () => clearTimeout(t);
  }, [tries, router]);
  return (
    <div className="notice warn" role="status" style={{ margin: "24px auto", maxWidth: 640 }}>
      <div><b>Estamos conectando con el servidor de planes.</b><p style={{ margin: "6px 0 12px" }}>{tries < 5 ? "Volvemos a intentarlo solos cada pocos segundos." : "El servidor sigue sin responder. Comprueba que la API esté encendida."}</p>
        <button className="btn" type="button" disabled={busy} onClick={() => start(() => router.refresh())}>{busy ? "Cargando…" : "Intentar ahora"}</button></div>
    </div>
  );
}
