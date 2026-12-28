"use client";

import { use, useEffect, useState } from "react";
import { AuthFrame } from "@/components/auth-frame";
import { Logo } from "@/components/connect";
import { Icon } from "@/components/ui";
import { ApiError, api } from "@/lib/api";
import { PROVIDER, nameOf, saveTrip, type Network } from "@/lib/connections";
import { date } from "@/lib/format";

type Req = { agency: string; brand: string; expires_at: string; connected: { platform_code: string; display_name: string }[]; networks: Network[] };

// CON-02 · Enlace seguro que recibe el cliente: autoriza sus cuentas sin usuario en Plannio.
export default function Conectar({ params }: { params: Promise<{ token: string }> }) {
  const { token } = use(params);
  const [r, setR] = useState<Req | null>(null);
  const [error, setError] = useState("");
  const [fail, setFail] = useState("");
  const [busy, setBusy] = useState("");
  const [open, setOpen] = useState("");
  useEffect(() => { api<Req>("/public/connect/" + token).then(setR).catch((e) => setError(e instanceof ApiError ? e.message : "El enlace no es válido.")); }, [token]);
  async function go(platform: string) {
    setBusy(platform);
    setFail("");
    try {
      const s = await api<{ authorization_url: string }>(`/public/connect/${token}/start`, { body: { platform } });
      saveTrip({ mode: "link", token });
      window.location.assign(s.authorization_url);
    } catch (e) { setFail(e instanceof ApiError ? e.message : "Ocurrió un error."); setBusy(""); }
  }
  if (!r) return <AuthFrame title="Conectar cuentas">{error ? <p className="notice bad" role="alert">{error}</p> : <p className="muted" role="status">Cargando…</p>}</AuthFrame>;
  const left = r.networks.filter((n) => !r.connected.some((c) => c.platform_code === n.platform));
  return (
    <AuthFrame title={left.length === 0 ? "Todo listo" : `Conecta las cuentas de ${r.brand}`} text={left.length === 0 ? `${r.agency} ya puede gestionar las cuentas que autorizaste. Puedes cerrar esta página.` : `${r.agency} te pide autorizar estas redes. El enlace vence el ${date(r.expires_at)}.`}>
      {fail && <p className="notice bad" role="alert">{fail}</p>}
      <ul className="cn-ask">{r.networks.map((n) => {
        const own = r.connected.filter((c) => c.platform_code === n.platform);
        return (
          <li key={n.platform}><div><Logo code={n.platform} size={26} /><span className="grow"><b>{nameOf(n.platform)}</b><small className={own.length ? "ok" : ""}>{own.length ? own.map((o) => o.display_name).join(", ") : <button type="button" className="linkish" aria-expanded={open === n.platform} onClick={() => setOpen(open === n.platform ? "" : n.platform)}>Qué permisos pide</button>}</small></span>
            {own.length ? <span className="ok"><Icon name="check" size={22} /><span className="sr-only">Conectada</span></span> : <button className="btn primary" disabled={!!busy} onClick={() => void go(n.platform)}>{busy === n.platform ? "Abriendo…" : "Autorizar"}<span className="sr-only"> {nameOf(n.platform)}</span></button>}</div>
            {open === n.platform && <ul className="cx-list">{n.permissions.map((p) => <li key={p.label}><Icon name="check" size={16} />{p.label}</li>)}</ul>}</li>
        );
      })}</ul>
      <p className="cn-safe"><Icon name="shield" size={18} />Autorizas en la página oficial de {[...new Set(r.networks.map((n) => PROVIDER[n.group]))].join(", ")}. Ni Plannio ni {r.agency} ven tu contraseña.</p>
    </AuthFrame>
  );
}
