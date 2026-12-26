"use client";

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
