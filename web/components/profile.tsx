"use client";

import { useState, type FormEvent } from "react";
import { PageHead } from "./shell";
import { useSession } from "./session";
import { Field, Load, useAction, useApi } from "./ui";
import { ApiError, api } from "@/lib/api";
import { dateTime } from "@/lib/format";

type Sess = { id: string; ip: string | null; user_agent: string | null; last_activity: string; current: boolean };

/** «Chrome en Windows» en lugar de la cadena técnica del navegador. */
const device = (ua: string | null) => {
  const pick = (list: [RegExp, string][], other: string) => list.find(([re]) => re.test(ua ?? ""))?.[1] ?? other;
  return `${pick([[/Edg\//, "Edge"], [/OPR\//, "Opera"], [/Firefox\//, "Firefox"], [/Chrome\//, "Chrome"], [/Safari\//, "Safari"]], "Navegador desconocido")} en ${pick([[/iPhone|iPad/, "iPhone o iPad"], [/Android/, "Android"], [/Windows/, "Windows"], [/Mac OS/, "Mac"], [/Linux/, "Linux"]], "otro equipo")}`;
};

/** NOT-04, ACC-02 y ACC-06 · Mi perfil: datos, contraseña, verificación en dos pasos y sesiones abiertas. */
export function Profile() {
  const { me, reload } = useSession();
  const { run, busy } = useAction();
  const sessions = useApi<{ data: Sess[] }>("/sessions");
  const [all, setAll] = useState(false);
  const [name, setName] = useState(me.user.name);
  const [phone, setPhone] = useState(me.user.phone ?? "");
  const [pw, setPw] = useState({ current: "", next: "" });
  const [pwError, setPwError] = useState("");
  const [setup, setSetup] = useState<null | { secret: string; otpauth_url: string }>(null);
  const [code, setCode] = useState("");
  const [codes, setCodes] = useState<string[] | null>(null);
  const [mfaError, setMfaError] = useState("");

  async function changePw(e: FormEvent) {
    e.preventDefault();
    setPwError("");
    try { await api("/profile/password", { method: "PUT", body: { current_password: pw.current, password: pw.next, password_confirmation: pw.next } }); setPw({ current: "", next: "" }); await run(async () => {}, "Contraseña cambiada. Cerramos tus otras sesiones."); sessions.reload(); }
    catch (err) { setPwError(err instanceof ApiError ? (err.first("current_password") ?? err.first("password") ?? err.message) : "Ocurrió un error."); }
  }
  async function enable(e: FormEvent) {
    e.preventDefault();
    setMfaError("");
    try { const r = await api<{ recovery_codes: string[] }>("/mfa/enable", { body: { code } }); setCodes(r.recovery_codes); setSetup(null); setCode(""); await reload(); }
    catch (err) { setMfaError(err instanceof ApiError ? err.message : "Ocurrió un error."); }
  }
  return (
    <>
      <PageHead title="Mi perfil" text={me.user.email} />
      <div className="grid cols-2">
        <section className="panel cfg-form"><div className="panel-h"><h2 className="grow">Mis datos</h2></div>
          <form noValidate onSubmit={(e) => { e.preventDefault(); void run(() => api("/profile", { method: "PUT", body: { name, phone } }).then(reload), "Perfil guardado"); }}>
            <Field label="Nombre y apellido" id="pf-n"><input className="input" id="pf-n" value={name} onChange={(e) => setName(e.target.value)} autoComplete="name" /></Field>
            <Field label="Celular" id="pf-p"><input className="input" id="pf-p" type="tel" value={phone} onChange={(e) => setPhone(e.target.value)} autoComplete="tel" /></Field>
            <button className="btn primary" disabled={busy}>Guardar</button>
          </form>
        </section>
        <section className="panel cfg-form"><div className="panel-h"><h2 className="grow">Contraseña</h2></div>
          <form onSubmit={changePw} noValidate>
            <Field label="Contraseña actual" id="pf-c"><input className="input" id="pf-c" type="password" value={pw.current} onChange={(e) => setPw({ ...pw, current: e.target.value })} autoComplete="current-password" /></Field>
            <Field label="Contraseña nueva" id="pf-x" hint="Mínimo 10 caracteres, con letras y números." error={pwError}><input className="input" id="pf-x" type="password" value={pw.next} onChange={(e) => setPw({ ...pw, next: e.target.value })} autoComplete="new-password" /></Field>
            <button className="btn primary">Cambiar contraseña</button>
          </form>
        </section>
        <section className="panel cfg-form"><div className="panel-h"><h2 className="grow">Verificación en dos pasos</h2></div>
          {codes ? (
            <div role="status"><p className="notice">Verificación activada. Guarda estos códigos de respaldo: cada uno sirve una sola vez y no volverán a mostrarse.</p><ul className="k-mono">{codes.map((c) => <li key={c}>{c}</li>)}</ul></div>
          ) : me.user.mfa_enabled ? <p className="notice">Está activa. Al ingresar te pediremos un código de tu aplicación.</p> : setup ? (
            <form onSubmit={enable} noValidate>
              <p>Agrega esta clave en tu aplicación de códigos (Google Authenticator, Authy u otra) y escribe el código de 6 dígitos:</p>
              <p className="k-mono" style={{ overflowWrap: "anywhere" }}>{setup.secret}</p>
              <Field label="Código de 6 dígitos" id="pf-m" error={mfaError}><input className="input" id="pf-m" inputMode="numeric" value={code} onChange={(e) => setCode(e.target.value)} autoComplete="one-time-code" /></Field>
              <button className="btn primary">Activar</button>
            </form>
          ) : <><p className="muted">Protege tu cuenta con un código adicional al ingresar.</p><button className="btn" onClick={() => api<{ secret: string; otpauth_url: string }>("/mfa/setup", { method: "POST" }).then(setSetup).catch(() => setMfaError("No pudimos iniciar la activación."))}>Activar verificación en dos pasos</button></>}
        </section>
        <section className="panel"><div className="panel-h"><h2 className="grow">Sesiones abiertas</h2><button className="btn small" onClick={() => run(() => api("/sessions", { method: "DELETE" }).then(sessions.reload), "Cerramos tus otras sesiones")}>Cerrar las demás</button></div>
          <Load q={sessions}>{(d) => <div>{(all ? d.data : d.data.slice(0, 5)).map((s) => <div className="alert" key={s.id}><div className="grow"><p><b>{s.current ? "Esta sesión" : "Otra sesión"}</b>, {s.ip ?? "IP desconocida"}</p><small>{device(s.user_agent)}<br />{dateTime(s.last_activity)}</small></div>{!s.current && <button className="btn small ghost" onClick={() => run(() => api("/sessions/" + s.id, { method: "DELETE" }).then(sessions.reload), "Sesión cerrada")}>Cerrar</button>}</div>)}{!all && d.data.length > 5 && <button className="btn small ghost" onClick={() => setAll(true)}>Ver las {d.data.length} sesiones</button>}</div>}</Load>
        </section>
      </div>
    </>
  );
}
