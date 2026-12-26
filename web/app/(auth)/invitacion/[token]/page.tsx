"use client";

import Link from "next/link";
import { use, useEffect, useState, type FormEvent } from "react";
import { AuthFrame } from "@/components/auth-frame";
import { ApiError, api } from "@/lib/api";

type Inv = { agency: string; email: string; role_name: string; user_exists: boolean };

// ACC-05 · Aceptar una invitación: quien ya tiene cuenta solo confirma; quien no, define su nombre y contraseña.
export default function Invitacion({ params }: { params: Promise<{ token: string }> }) {
  const { token } = use(params);
  const [inv, setInv] = useState<Inv | null>(null);
  const [error, setError] = useState("");
  const [done, setDone] = useState(false);
  const [name, setName] = useState("");
  const [password, setPassword] = useState("");
  useEffect(() => { api<Inv>("/auth/invitations/" + token).then(setInv).catch((e) => setError(e instanceof ApiError ? e.message : "La invitación no es válida.")); }, [token]);
  async function submit(e: FormEvent) {
    e.preventDefault();
    setError("");
    try { await api(`/auth/invitations/${token}/accept`, { body: inv!.user_exists ? {} : { name, password, password_confirmation: password } }); setDone(true); }
    catch (err) { setError(err instanceof ApiError ? (err.first("password") ?? err.first("name") ?? err.message) : "Ocurrió un error."); }
  }
  if (done) return <AuthFrame title="¡Listo!"><p className="notice" role="status">Ya formas parte de {inv?.agency}.</p><Link className="btn primary block" href="/ingresar">Ingresar</Link></AuthFrame>;
  if (!inv) return <AuthFrame title="Invitación">{error ? <p className="notice bad" role="alert">{error}</p> : <p className="muted" role="status">Cargando…</p>}</AuthFrame>;
  return (
    <AuthFrame title={`Únete a ${inv.agency}`} text={`Te invitaron como ${inv.role_name} con el correo ${inv.email}.`}>
      <form onSubmit={submit} noValidate>
        {!inv.user_exists && (
          <>
            <div className="field"><label htmlFor="iv-n">Nombre y apellido</label><input className="input" id="iv-n" value={name} onChange={(e) => setName(e.target.value)} autoComplete="name" required /></div>
            <div className="field"><label htmlFor="iv-p">Crea tu contraseña</label><input className="input" id="iv-p" type="password" value={password} onChange={(e) => setPassword(e.target.value)} autoComplete="new-password" required aria-describedby="iv-h" /><small className="fhint" id="iv-h">Mínimo 10 caracteres, con letras y números.</small></div>
          </>
        )}
        <p className="form-err" role="alert" hidden={!error}>{error}</p>
        <button className="btn primary block" type="submit">Aceptar invitación</button>
      </form>
    </AuthFrame>
  );
}
