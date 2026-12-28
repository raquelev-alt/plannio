"use client";

import { useState } from "react";
import { DemoFlag, Icon, Modal, Plat } from "./ui";
import { NetLogo, hasLogo } from "./net-logo";
import { ApiError, api } from "@/lib/api";
import { NET, PROVIDER, SECTIONS, list, nameOf, saveTrip, type Candidate, type Exchange, type Network } from "@/lib/connections";

export const Logo = ({ code, size = 30 }: { code: string; size?: number }) => <span className="cx-logo">{hasLogo(code) ? <NetLogo code={code} size={size} /> : <Plat code={code} />}</span>;

/** «+ Conectar»: elegir la red, ver qué permisos pide y salir a su pantalla oficial de autorización. */
export function ConnectModal({ brand, brandName, networks, demo, first, connected, onClose }: { brand: string; brandName: string; networks: Network[]; demo: boolean; first?: string; connected: string[]; onClose: () => void }) {
  const [code, setCode] = useState(first ?? "");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const net = networks.find((n) => n.platform === code);

  async function go() {
    setBusy(true);
    setError("");
    try {
      const s = await api<{ authorization_url: string }>(`/brands/${brand}/connections/${net!.group}/start`, { body: { platforms: [code] } });
      saveTrip({ mode: "app", brand });
      window.location.assign(s.authorization_url);
    } catch (e) { setError(e instanceof ApiError ? e.message : "Ocurrió un error."); setBusy(false); }
  }

  if (!net) {
    return (
      <Modal title="Conectar una red" onClose={onClose} wide>
        <p className="muted" style={{ margin: 0 }}>Elige qué cuenta de <b>{brandName}</b> quieres conectar.</p>
        {SECTIONS.map(([title, codes]) => (
          <section key={title} className="cn-sec" aria-label={title}><h3>{title}</h3>
            <div className="cn-nets">{codes.map((c) => {
              const n = networks.find((x) => x.platform === c);
              if (!n) return null;
              return <button key={c} className="cn-net" onClick={() => setCode(c)}><Logo code={c} size={28} /><span><b>{nameOf(c)}</b><small>{connected.includes(c) ? "Agregar otra cuenta" : n.configured || demo ? "Lista para conectar" : "Falta activar la app"}</small></span><Icon name="right" size={17} /></button>;
            })}</div>
          </section>
        ))}
      </Modal>
    );
  }
  const ready = net.configured || demo;
  return (
    <Modal title={`Conectar ${nameOf(code)}`} onClose={onClose}>
      <div className="cx-pair" aria-hidden="true"><span className="logo-mark"><Icon name="spark" size={24} /></span><i /><Icon name="link" size={20} /><i /><Logo code={code} size={34} /></div>
      <p style={{ margin: 0 }}>{NET[code]} Se conectará a <b>{brandName}</b>.</p>
      {net.permissions.length > 0 && <div className="cn-perms"><h3>{PROVIDER[net.group]} te pedirá permiso para:</h3><ul className="cx-list">{net.permissions.map((p) => <li key={p.label}><Icon name="check" size={17} />{p.label}</li>)}</ul></div>}
      <p className="cn-safe"><Icon name="shield" size={18} />Inicias sesión en {PROVIDER[net.group]}, no en Plannio. Nunca vemos tu contraseña, el permiso se guarda cifrado y puedes retirarlo cuando quieras.</p>
      {demo && <p className="notice warn"><DemoFlag>PRUEBAS</DemoFlag><span>Este servidor está en modo de pruebas automáticas. No se abrirá la red real.</span></p>}
      {!ready && <p className="notice warn" role="status"><Icon name="alert" size={20} /><span>Falta activar la aplicación oficial de {PROVIDER[net.group]}. Quien administra Plannio debe cargar sus claves en la Consola, dentro de Integraciones.</span></p>}
      {error && <p className="notice bad" role="alert">{error}</p>}
      <div className="actions"><button className="btn" onClick={() => (first ? onClose() : setCode(""))}>{first ? "Cancelar" : "Elegir otra red"}</button><button className="btn primary" disabled={busy || !ready} onClick={go}>{busy ? "Abriendo…" : `Continuar en ${PROVIDER[net.group]}`}</button></div>
    </Modal>
  );
}

/** Cuentas que la red devolvió: la persona marca cuáles usará esta marca. Nada queda conectado hasta guardar. */
export function AccountPicker({ data, busy, onSave, onCancel }: { data: Exchange; busy: boolean; onSave: (keys: string[]) => void; onCancel: () => void }) {
  const free = data.accounts.filter((a) => !a.other_brand);
  const [picked, setPicked] = useState<string[]>(() => free.filter((a) => a.already || free.length === 1).map((a) => a.key));
  const lacks = (a: Candidate) => a.missing.map((m) => (typeof m === "string" ? m : m.label));
  const by = [...new Set(data.accounts.map((a) => a.platform))];
  return (
    <form onSubmit={(e) => { e.preventDefault(); onSave(picked); }}>
      {data.problems.map((p) => <p className="notice warn" key={p.platform + p.message}><Icon name="alert" size={20} /><span><b>{nameOf(p.platform)}.</b> {p.message}</span></p>)}
      {data.accounts.length === 0 && <p className="notice warn" role="status"><Icon name="alert" size={20} /><span>La red no devolvió ninguna cuenta. Comprueba que tu usuario administre la página o la cuenta de empresa, y que la hayas marcado al dar el permiso.</span></p>}
      {by.map((p) => (
        <fieldset className="cn-pk" key={p}><legend>{nameOf(p)}</legend>{data.accounts.filter((a) => a.platform === p).map((a) => (
          <label key={a.key} className={a.other_brand ? "off" : ""}>
            <input type="checkbox" checked={picked.includes(a.key)} disabled={!!a.other_brand} onChange={(e) => setPicked(e.target.checked ? [...picked, a.key] : picked.filter((k) => k !== a.key))} />
            <Avatar name={a.name} picture={a.picture} code={p} />
            <span><b>{a.name}</b><small>{[a.handle, a.currency].filter(Boolean).join(", ")}</small>
              {a.other_brand ? <small className="late">Ya está conectada en otra marca{typeof a.other_brand === "string" ? `: ${a.other_brand}` : ""}</small> : a.already ? <small className="ok">Ya conectada, se renovará el permiso</small> : null}
              {lacks(a).length > 0 && <small className="late">No aceptaste: {list(lacks(a)).toLowerCase()}</small>}</span>
          </label>
        ))}</fieldset>
      ))}
      <div className="actions"><button className="btn" type="button" onClick={onCancel}>Cancelar</button><button className="btn primary" disabled={busy || picked.length === 0}>{busy ? "Guardando…" : picked.length > 1 ? `Conectar ${picked.length} cuentas` : "Conectar cuenta"}</button></div>
    </form>
  );
}

export function Avatar({ name, picture, code }: { name: string; picture: string | null; code: string }) {
  const [bad, setBad] = useState(false);
  // eslint-disable-next-line @next/next/no-img-element
  return <span className="cn-av" aria-hidden="true">{picture && !bad ? <img src={picture} alt="" referrerPolicy="no-referrer" onError={() => setBad(true)} /> : name.slice(0, 1).toUpperCase()}<i>{hasLogo(code) ? <NetLogo code={code} size={15} /> : <Plat code={code} small />}</i></span>;
}
