"use client";

import Link from "next/link";
import { useState, type FormEvent } from "react";
import { AuthFrame } from "@/components/auth-frame";
import { ApiError, api } from "@/lib/api";

export default function Restablecer() {
  const [password, setPassword] = useState("");
  const [confirm, setConfirm] = useState("");
  const [error, setError] = useState("");
  const [done, setDone] = useState(false);
  async function submit(e: FormEvent) {
    e.preventDefault();
    setError("");
    const p = new URLSearchParams(window.location.search);
    if (password !== confirm) { setError("Las contraseñas no coinciden."); return; }
    try { await api("/auth/reset", { body: { email: p.get("email"), token: p.get("token"), password, password_confirmation: confirm } }); setDone(true); }
    catch (err) { setError(err instanceof ApiError ? (err.first("password") ?? err.first("token") ?? err.message) : "Ocurrió un error."); }
  }
  return (
    <AuthFrame title="Crea una contraseña nueva" text="Mínimo 10 caracteres, con letras y números.">
      {done ? <><p className="notice" role="status">Tu contraseña se cambió y cerramos tus otras sesiones.</p><Link className="btn primary block" href="/ingresar">Ingresar</Link></> : (
        <form onSubmit={submit} noValidate>
          <div className="field"><label htmlFor="rs-p">Contraseña nueva</label><input className="input" id="rs-p" type="password" value={password} onChange={(e) => setPassword(e.target.value)} autoComplete="new-password" required /></div>
          <div className="field"><label htmlFor="rs-c">Repite la contraseña</label><input className="input" id="rs-c" type="password" value={confirm} onChange={(e) => setConfirm(e.target.value)} autoComplete="new-password" required /></div>
          <p className="form-err" role="alert" hidden={!error}>{error}</p>
          <button className="btn primary block" type="submit">Guardar contraseña</button>
        </form>
      )}
    </AuthFrame>
  );
}
