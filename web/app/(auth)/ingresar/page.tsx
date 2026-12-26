"use client";

import Link from "next/link";
import { useRef, useState, type FormEvent } from "react";
import { AuthFrame } from "@/components/auth-frame";
import { ApiError, api } from "@/lib/api";
import type { Me } from "@/components/session";

// ACC-01 y ACC-02 · Ingreso con correo y contraseña; si la cuenta tiene verificación en dos pasos, pide el código.
export default function Ingresar() {
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [remember, setRemember] = useState(true);
  const [code, setCode] = useState("");
  const [step, setStep] = useState<"login" | "mfa">("login");
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  const mail = useRef<HTMLInputElement>(null);

  const enter = (me: Me) => {
    const back = new URLSearchParams(window.location.search).get("volver");
    // Solo se vuelve a rutas internas de la zona que le corresponde (evita redirecciones abiertas).
    const safe = back && back.startsWith("/") && !back.startsWith("//") && back.startsWith(me.home.split("/").slice(0, 2).join("/"));
    window.location.assign(safe ? back : me.home);
  };

  async function submit(e: FormEvent) {
    e.preventDefault();
    setError("");
    if (step === "login" && !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email.trim())) {
      setError("Escribe un correo válido");
      mail.current?.focus();
      return;
    }
    setBusy(true);
    try {
      if (step === "login") {
        const r = await api<Me & { mfa_required?: boolean }>("/auth/login", { body: { email: email.trim(), password, remember } });
        if (r.mfa_required) { setStep("mfa"); return; }
        enter(r);
      } else {
        enter(await api<Me>("/auth/mfa", { body: { code } }));
      }
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Ocurrió un error. Inténtalo de nuevo.");
      if (step === "login") mail.current?.focus();
    } finally {
      setBusy(false);
    }
  }

  return (
    <AuthFrame title={step === "login" ? "Ingresa a Plannio" : "Verificación en dos pasos"} text={step === "login" ? "Gestiona las redes y anuncios de todas tus marcas." : "Escribe el código de 6 dígitos de tu aplicación de códigos, o un código de respaldo."}>
      <form onSubmit={submit} noValidate>
        {step === "login" ? (
          <>
            <div className="field">
              <label htmlFor="au-mail">Correo</label>
              <input className="input" id="au-mail" ref={mail} type="email" value={email} onChange={(e) => setEmail(e.target.value)} placeholder="tu@agencia.pe" autoComplete="email" required aria-describedby={error ? "au-err" : undefined} />
            </div>
            <div className="field">
              <label htmlFor="au-pass">Contraseña</label>
              <input className="input" id="au-pass" type="password" value={password} onChange={(e) => setPassword(e.target.value)} autoComplete="current-password" required />
              <Link href="/recuperar" className="small-link">¿La olvidaste?</Link>
            </div>
            <label className="check"><input type="checkbox" checked={remember} onChange={(e) => setRemember(e.target.checked)} /> Mantener la sesión iniciada en este equipo</label>
          </>
        ) : (
          <div className="field">
            <label htmlFor="au-code">Código</label>
            <input className="input" id="au-code" inputMode="text" autoComplete="one-time-code" value={code} onChange={(e) => setCode(e.target.value)} autoFocus required />
          </div>
        )}
        <p className="form-err" id="au-err" role="alert" hidden={!error}>{error}</p>
        <button className="btn primary block" type="submit" disabled={busy}>{busy ? "Ingresando…" : step === "login" ? "Ingresar" : "Verificar"}</button>
      </form>
      <p className="center muted">¿Tu agencia aún no usa Plannio? <Link href="/registro">Crea una cuenta</Link></p>
    </AuthFrame>
  );
}
