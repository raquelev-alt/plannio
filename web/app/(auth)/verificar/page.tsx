"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { AuthFrame } from "@/components/auth-frame";
import { ApiError, api } from "@/lib/api";

// ACC-05 · Confirmación del correo con enlace firmado.
export default function Verificar() {
  const [state, setState] = useState<"wait" | "ok" | string>("wait");
  useEffect(() => {
    const p = new URLSearchParams(window.location.search);
    api("/auth/verify-email", { body: { u: p.get("u"), e: Number(p.get("e")), s: p.get("s") } })
      .then(() => setState("ok")).catch((e) => setState(e instanceof ApiError ? e.message : "El enlace no es válido."));
  }, []);
  return (
    <AuthFrame title="Confirmación del correo">
      {state === "wait" ? <p className="muted" role="status">Confirmando tu correo…</p> : state === "ok" ? <p className="notice" role="status">Tu correo quedó confirmado.</p> : <p className="notice bad" role="alert">{state}</p>}
      <Link className="btn primary block" href="/ingresar">Ingresar</Link>
    </AuthFrame>
  );
}
