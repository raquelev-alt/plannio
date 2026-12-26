"use client";

import Link from "next/link";
import { useState, type FormEvent } from "react";
import { AuthFrame } from "@/components/auth-frame";
import { ApiError, api } from "@/lib/api";

// ACC-03 · Recuperar contraseña. El mensaje es el mismo exista o no el correo.
export default function Recuperar() {
  const [email, setEmail] = useState("");
  const [done, setDone] = useState("");
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  async function submit(e: FormEvent) {
    e.preventDefault();
    setError("");
    setBusy(true);
    try { setDone((await api<{ message: string }>("/auth/forgot", { body: { email: email.trim() } })).message); }
    catch (err) { setError(err instanceof ApiError ? (err.first("email") ?? err.message) : "Ocurrió un error."); }
    finally { setBusy(false); }
  }
  return (
    <AuthFrame title="Recupera tu contraseña" text="Te enviaremos un enlace para crear una contraseña nueva.">
      {done ? <p className="notice" role="status">{done}</p> : (
        <form onSubmit={submit} noValidate>
          <div className="field"><label htmlFor="rc-mail">Correo</label><input className="input" id="rc-mail" type="email" value={email} onChange={(e) => setEmail(e.target.value)} autoComplete="email" required /></div>
          <p className="form-err" role="alert" hidden={!error}>{error}</p>
          <button className="btn primary block" type="submit" disabled={busy}>Enviar enlace</button>
        </form>
      )}
      <p className="center muted"><Link href="/ingresar">Volver a ingresar</Link></p>
    </AuthFrame>
  );
}
