"use client";

import Link from "next/link";
import { useState } from "react";
import { AuthFrame } from "@/components/auth-frame";
import { SessionGate, useSession, type Me } from "@/components/session";
import { ApiError, api } from "@/lib/api";
import { initials } from "@/lib/format";

function Chooser() {
  const { me } = useSession();
  const [error, setError] = useState("");
  async function choose(tenant: string) {
    try { const r = await api<Me>("/auth/select-agency", { body: { tenant_id: tenant } }); window.location.assign(r.home); }
    catch (e) { setError(e instanceof ApiError ? e.message : "Ocurrió un error."); }
  }
  if (me.agencies.length === 0) return (
    <AuthFrame title="Tu cuenta no tiene una agencia activa" text="Puede que te hayan quitado el acceso o que la invitación venciera. Pide a quien administra tu agencia que te invite otra vez.">
      <div className="stack">
        <Link className="btn primary block" href="/registro">Crear mi propia agencia</Link>
        <button className="btn block" onClick={() => { void api("/auth/logout", { method: "POST" }).finally(() => window.location.assign("/ingresar")); }}>Salir</button>
      </div>
    </AuthFrame>
  );
  return (
    <AuthFrame title="Elige una agencia" text="Tu cuenta pertenece a varias agencias. Puedes cambiar de agencia cuando quieras.">
      <div className="stack">
        {me.agencies.map((a) => (
          <button key={a.tenant_id} className="btn block" style={{ justifyContent: "flex-start", height: "auto", padding: 12 }} onClick={() => choose(a.tenant_id)}>
            <span className="u-av" aria-hidden="true">{initials(a.name)}</span>
            <span style={{ textAlign: "left" }}><b>{a.name}</b><br /><small className="muted">{a.role_name}</small></span>
          </button>
        ))}
      </div>
      <p className="form-err" role="alert" hidden={!error}>{error}</p>
    </AuthFrame>
  );
}

export default function ElegirAgencia() {
  return <SessionGate zone="any"><Chooser /></SessionGate>;
}
