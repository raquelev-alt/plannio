"use client";

import { useState, type FormEvent } from "react";
import { BrandSelect, useBrand } from "@/components/brand-select";
import { PageHead } from "@/components/shell";
import { useSession } from "@/components/session";
import { DemoFlag, Empty, Field, Load, Modal, Pill, Plat, useAction, useApi } from "@/components/ui";
import { ApiError, api } from "@/lib/api";
import { date } from "@/lib/format";

type Conn = {
  can_manage: boolean;
  accounts: { id: string; platform_code: string; platform_name: string; display_name: string; handle: string | null; status: string; token_expires_at: string | null; admin_action_required: boolean }[];
  groups: { group: string; platforms: string[]; demo: boolean }[];
};
const GROUP: Record<string, string> = { meta: "Meta (Facebook, Instagram y Meta Ads)", google: "Google (Analytics, YouTube, Business y Ads)", tiktok: "TikTok", linkedin: "LinkedIn" };

// CON-01 y CON-02 · Conexiones por marca y enlace para que el cliente conecte sus cuentas.
export default function Conexiones() {
  const { can } = useSession();
  const { brands, id: brand, choose, q: bq } = useBrand();
  const q = useApi<Conn>(brand ? `/brands/${brand}/connections` : null);
  const { run, busy } = useAction();
  const [link, setLink] = useState(false);
  const [email, setEmail] = useState("");
  const [sent, setSent] = useState("");
  const [error, setError] = useState("");

  async function connect(group: string, demo: boolean) {
    await run(async () => {
      const s = await api<{ demo: boolean; state: string; authorization_url: string | null }>(`/brands/${brand}/connections/${group}/start`, { method: "POST" });
      if (!s.demo && s.authorization_url) { window.location.assign(s.authorization_url); return; }
      await api("/connections/complete", { body: { state: s.state } });
      q.reload();
    }, demo ? "Cuentas de prueba conectadas (DEMO)" : undefined);
  }
  async function sendLink(e: FormEvent) {
    e.preventDefault();
    setError("");
    try { await api(`/brands/${brand}/connection-requests`, { body: { email: email.trim(), platforms: ["facebook", "instagram"] } }); setSent(email.trim()); setEmail(""); }
    catch (err) { setError(err instanceof ApiError ? (err.first("email") ?? err.message) : "Ocurrió un error."); }
  }

  return (
    <>
      <PageHead title="Conexiones" text="Cuentas de redes y anuncios conectadas a cada marca, siempre con la API oficial de cada plataforma.">
        {brands.length > 0 && <BrandSelect brands={brands} value={brand} onChange={choose} />}
        {can("connections.request") && brand && <button className="btn" onClick={() => { setSent(""); setLink(true); }}>Enviar enlace al cliente</button>}
      </PageHead>
      <Load q={bq} empty={(d) => (d.data.length === 0 ? <Empty title="Aún no tienes marcas" text="Crea una marca para conectar sus redes." /> : null)}>
        {() => (
          <Load q={q}>
            {(d) => (
              <div className="stack">
                {d.groups.some((g) => g.demo) && <p className="notice warn"><DemoFlag>DEMO</DemoFlag><span>Las redes marcadas como DEMO usan el conector de prueba: no se conectan a cuentas reales ni publican. Pasan a real cuando la empresa obtenga el acceso aprobado de cada plataforma y cargue sus credenciales.</span></p>}
                {d.can_manage && (
                  <section className="panel"><div className="panel-h"><h2 className="grow">Conectar</h2></div>
                    <div className="row-actions">{d.groups.map((g) => <button key={g.group} className="btn" disabled={busy} onClick={() => connect(g.group, g.demo)}>{GROUP[g.group] ?? g.group} {g.demo && <DemoFlag>DEMO</DemoFlag>}</button>)}</div>
                  </section>
                )}
                <section className="panel"><div className="panel-h"><h2 className="grow">Cuentas conectadas</h2></div>
                  {d.accounts.length === 0 ? <Empty title="Sin cuentas conectadas" text="Conecta las redes de esta marca o envía un enlace seguro a tu cliente para que las autorice." /> : (
                    <div className="table-wrap" tabIndex={0} role="region" aria-label="Cuentas conectadas">
                      <table><thead><tr><th>Red</th><th>Cuenta</th><th>Estado</th><th>Vence</th><th /></tr></thead>
                        <tbody>{d.accounts.map((a) => <tr key={a.id}><td><Plat code={a.platform_code} small /> {a.platform_name}</td><td><b>{a.display_name}</b>{a.handle ? <><br /><small className="faint">{a.handle}</small></> : null}</td><td><Pill status={a.status} /></td><td className="num">{date(a.token_expires_at)}</td>
                          <td className="r">{d.can_manage && <button className="btn small ghost" disabled={busy} onClick={() => window.confirm(`¿Desconectar ${a.display_name}? Se borrarán sus credenciales guardadas.`) && run(() => api(`/connections/${a.id}`, { method: "DELETE" }).then(q.reload), "Cuenta desconectada y credenciales eliminadas")}>Desconectar<span className="sr-only"> {a.display_name}</span></button>}</td></tr>)}</tbody></table>
                    </div>
                  )}
                </section>
              </div>
            )}
          </Load>
        )}
      </Load>
      {link && (
        <Modal title="Enviar enlace de conexión" onClose={() => setLink(false)}>
          {sent ? <p className="notice" role="status">Enviamos el enlace a {sent}. Vence en 7 días.</p> : (
            <form onSubmit={sendLink} noValidate>
              <p className="muted">Tu cliente autoriza sus cuentas desde un enlace seguro, sin compartir contraseñas ni tener usuario en Plannio.</p>
              <Field label="Correo del cliente" id="cl-m" error={error}><input className="input" id="cl-m" type="email" value={email} onChange={(e) => setEmail(e.target.value)} /></Field>
              <div className="actions"><button className="btn" type="button" onClick={() => setLink(false)}>Cancelar</button><button className="btn primary" type="submit">Enviar enlace</button></div>
            </form>
          )}
        </Modal>
      )}
    </>
  );
}
