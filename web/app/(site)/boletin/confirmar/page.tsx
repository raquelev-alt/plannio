"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { ApiError, api } from "@/lib/api";

export default function ConfirmarBoletin() {
  const [state, setState] = useState("Confirmando tu suscripción…");
  useEffect(() => {
    const p = new URLSearchParams(window.location.search);
    api("/public/subscribe/confirm", { body: { id: p.get("id"), s: p.get("s") } }).then(() => setState("¡Listo! Tu suscripción al boletín quedó confirmada.")).catch((e) => setState(e instanceof ApiError ? e.message : "El enlace no es válido."));
  }, []);
  return <main className="err-page"><h1>Boletín de Plannio</h1><p role="status">{state}</p><Link className="btn primary" href="/">Ir al inicio</Link></main>;
}
