"use client";

import { useState, type FormEvent } from "react";
import { BrandSelect, useBrand } from "@/components/brand-select";
import { NetLogo, hasLogo } from "@/components/net-logo";
import { PageHead } from "@/components/shell";
import { useSession } from "@/components/session";
import { Confirm, DemoFlag, Empty, Field, Icon, Load, Modal, Pill, Plat, useAction, useApi } from "@/components/ui";
import { ApiError, api } from "@/lib/api";
import { PLATFORM, date, dateTime } from "@/lib/format";

type Account = { id: string; platform_code: string; platform_name: string; display_name: string; handle: string | null; status: string; token_expires_at: string | null; last_synced_at: string | null; admin_action_required: boolean };
type Conn = { can_manage: boolean; accounts: Account[]; groups: { group: string; platforms: string[]; demo: boolean }[] };
const NET: Record<string, string> = {
  facebook: "Publica en tu página y mide su alcance.", instagram: "Fotos, carruseles, reels e historias.", tiktok: "Publica videos y revisa su rendimiento.", linkedin: "Contenido para la página de empresa.",
  youtube: "Videos y Shorts en tu canal.", google_business: "Novedades y reseñas de tu local.", meta_ads: "Resultados de tus anuncios en Meta.", google_ads: "Resultados de tus campañas en Google.", ga4: "Visitas y conversiones de tu sitio web.",
};
const SECTIONS: [string, string[]][] = [["Redes sociales", ["facebook", "instagram", "tiktok", "linkedin", "youtube", "google_business"]], ["Anuncios y analítica", ["meta_ads", "google_ads", "ga4"]]];
const nameOf = (code: string) => PLATFORM[code]?.[2] ?? code;
const list = (names: string[]) => (names.length < 2 ? names.join("") : names.slice(0, -1).join(", ") + " y " + names[names.length - 1]);

// CON-01 y CON-02 · Conexiones por marca y enlace para que el cliente conecte sus cuentas.
export default function Conexiones() {
  const { can } = useSession();
  const { brands, id: brand, choose, q: bq } = useBrand();
  const q = useApi<Conn>(brand ? `/brands/${brand}/connections` : null);
  const { run, busy } = useAction();
  const [link, setLink] = useState(false);
  const [start, setStart] = useState<{ code: string; again: boolean } | null>(null);
  const [off, setOff] = useState<Account | null>(null);
  const brandName = brands.find((b) => b.id === brand)?.name ?? "";

  async function connect(group: string, demo: boolean) {
    const ok = await run(async () => {
      const s = await api<{ demo: boolean; state: string; authorization_url: string | null }>(`/brands/${brand}/connections/${group}/start`, { method: "POST" });
      if (!s.demo && s.authorization_url) { window.location.assign(s.authorization_url); return; }
      await api("/connections/complete", { body: { state: s.state } });
      q.reload();
    }, demo ? "Cuentas de prueba conectadas (DEMO)" : undefined);
    if (ok) setStart(null);
  }

  return (
    <>
      <PageHead title="Conexiones" text="Las cuentas de cada marca, siempre con la autorización oficial de cada red.">
        {brands.length > 0 && <BrandSelect brands={brands} value={brand} onChange={choose} />}
        {can("connections.request") && brand && <button className="btn" onClick={() => setLink(true)}><Icon name="send" size={16} />Enviar enlace al cliente</button>}
      </PageHead>
      <Load q={bq} empty={(d) => (d.data.length === 0 ? <Empty title="Aún no tienes marcas" text="Crea una marca para conectar sus redes." /> : null)}>
        {() => (
          <Load q={q}>
            {(d) => {
              const g = start && d.groups.find((x) => x.platforms.includes(start.code));
              const due = d.accounts.filter((a) => a.status !== "connected");
              return (
                <>
                  <div className={"cx-sum" + (due.length ? " warn" : "")}>
                    <span className="cx-ic"><Icon name={due.length ? "alert" : "plug"} size={22} /></span>
                    <div className="grow"><b>{d.accounts.length === 0 ? `${brandName} aún no tiene cuentas conectadas` : `${brandName} tiene ${d.accounts.length} ${d.accounts.length === 1 ? "cuenta conectada" : "cuentas conectadas"}`}</b>
                      <p>{due.length ? `Hay que renovar el acceso de ${list(due.map((a) => nameOf(a.platform_code)))} para no interrumpir las publicaciones.` : d.accounts.length ? "Todos los accesos están al día." : "Conéctalas desde aquí o envía un enlace seguro a tu cliente para que las autorice."}</p></div>
                    <span className="plat-row">{d.accounts.map((a) => <Plat key={a.id} code={a.platform_code} />)}</span>
                  </div>
                  {SECTIONS.map(([title, codes]) => (
                    <section className="cx-sec" key={title} aria-label={title}>
                      <h2>{title}</h2>
                      <div className="cx-grid">{codes.map((code) => {
                        const own = d.accounts.filter((a) => a.platform_code === code), group = d.groups.find((x) => x.platforms.includes(code));
                        return (
                          <article className={"cx" + (own.length ? " on" : "")} key={code}>
                            <header><span className="cx-logo">{hasLogo(code) ? <NetLogo code={code} size={30} /> : <Plat code={code} />}</span><div className="grow"><h3>{nameOf(code)}</h3><p>{NET[code]}</p></div>{group?.demo && <DemoFlag>DEMO</DemoFlag>}</header>
                            {own.map((a) => (
                              <div className="cx-acc" key={a.id}>
                                <div><b>{a.display_name}</b><small>{a.handle}</small></div><Pill status={a.status} />
                                <small className="cx-meta">{a.last_synced_at && <span>Actualizada {dateTime(a.last_synced_at)}</span>}{a.token_expires_at && <span className={a.status !== "connected" ? "late" : ""}>El acceso vence el {date(a.token_expires_at)}</span>}</small>
                                {d.can_manage && <div className="cx-do">{a.status !== "connected" && <button className="btn small primary" onClick={() => setStart({ code, again: true })}>Renovar acceso<span className="sr-only"> de {nameOf(code)}</span></button>}<button className="btn small" onClick={() => setOff(a)}>Desconectar<span className="sr-only"> {a.display_name} de {nameOf(code)}</span></button></div>}
                              </div>
                            ))}
                            {own.length === 0 && <footer>{d.can_manage && group ? <button className="btn cx-go" onClick={() => setStart({ code, again: false })}><Icon name="plus" size={16} />Conectar<span className="sr-only"> {nameOf(code)}</span></button> : <small>Sin conectar</small>}</footer>}
                          </article>
                        );
                      })}</div>
                    </section>
                  ))}
                  {d.groups.some((x) => x.demo) && <p className="notice warn"><DemoFlag>DEMO</DemoFlag><span>Estas redes usan el conector de prueba: no se conectan a cuentas reales ni publican. Pasan a real cuando la empresa obtenga el acceso aprobado de cada plataforma y cargue sus credenciales.</span></p>}
                  {start && g && (
                    <Modal title={`${start.again ? "Renovar" : "Conectar"} ${nameOf(start.code)}`} onClose={() => setStart(null)}>
                      <div className="cx-pair" aria-hidden="true"><span className="logo-mark"><Icon name="spark" size={24} /></span><i /><Icon name="link" size={20} /><i /><span className="cx-logo">{hasLogo(start.code) ? <NetLogo code={start.code} size={34} /> : <Plat code={start.code} />}</span></div>
                      <p style={{ margin: 0 }}>Se autoriza para <b>{brandName}</b>{g.platforms.length > 1 ? <>, junto con {list(g.platforms.filter((p) => p !== start.code).map(nameOf))}, porque comparten la misma cuenta.</> : "."}</p>
                      <ul className="cx-list"><li><Icon name="check" size={17} />Plannio nunca ve ni guarda la contraseña de la red.</li><li><Icon name="check" size={17} />El permiso se guarda cifrado y puedes retirarlo cuando quieras.</li></ul>
                      {g.demo && <p className="notice warn"><DemoFlag>DEMO</DemoFlag><span>Se crearán cuentas de prueba. No se abrirá la red real.</span></p>}
                      <div className="actions"><button className="btn" onClick={() => setStart(null)}>Cancelar</button><button className="btn primary" disabled={busy} onClick={() => connect(g.group, g.demo)}>{g.demo ? "Conectar cuentas de prueba" : `Continuar en ${nameOf(start.code)}`}</button></div>
                    </Modal>
                  )}
                </>
              );
            }}
          </Load>
        )}
      </Load>
      {off && <Confirm title={`Desconectar ${off.display_name}`} text={`Se borrarán las credenciales guardadas de ${nameOf(off.platform_code)} y ya no se podrá publicar en esa cuenta hasta volver a conectarla. Las publicaciones y las métricas anteriores se conservan.`} action="Sí, desconectar" danger busy={busy} onClose={() => setOff(null)}
        onConfirm={async () => { if (await run(() => api(`/connections/${off.id}`, { method: "DELETE" }).then(q.reload), "Cuenta desconectada y credenciales eliminadas")) setOff(null); }} />}
      {link && <SendLink brand={brand} name={brandName} onClose={() => setLink(false)} />}
    </>
  );
}

function SendLink({ brand, name, onClose }: { brand: string; name: string; onClose: () => void }) {
  const [email, setEmail] = useState("");
  const [nets, setNets] = useState(["facebook", "instagram"]);
  const [sent, setSent] = useState("");
  const [error, setError] = useState("");
  async function send(e: FormEvent) {
    e.preventDefault();
    setError("");
    if (nets.length === 0) { setError("Elige al menos una red."); return; }
    try { await api(`/brands/${brand}/connection-requests`, { body: { email: email.trim(), platforms: nets } }); setSent(email.trim()); }
    catch (err) { setError(err instanceof ApiError ? (err.first("email") ?? err.message) : "Ocurrió un error."); }
  }
  return (
    <Modal title="Enviar enlace de conexión" onClose={onClose}>
      {sent ? <><p className="notice" role="status">Enviamos el enlace a {sent}. Vence en 7 días.</p><div className="actions"><button className="btn primary" onClick={onClose}>Listo</button></div></> : (
        <form onSubmit={send} noValidate>
          <p className="muted" style={{ marginTop: 0 }}>Tu cliente autoriza las cuentas de {name} desde un enlace seguro, sin compartir contraseñas ni tener usuario en Plannio.</p>
          <Field label="Correo del cliente" id="cl-m" error={error}><input className="input" id="cl-m" type="email" value={email} onChange={(e) => setEmail(e.target.value)} /></Field>
          <fieldset className="picks"><legend>Redes que debe autorizar</legend>{Object.keys(NET).map((c) => <label key={c}><input type="checkbox" checked={nets.includes(c)} onChange={(e) => setNets(e.target.checked ? [...nets, c] : nets.filter((x) => x !== c))} />{hasLogo(c) && <NetLogo code={c} size={18} />}{nameOf(c)}</label>)}</fieldset>
          <div className="actions"><button className="btn" type="button" onClick={onClose}>Cancelar</button><button className="btn primary" type="submit">Enviar enlace</button></div>
        </form>
      )}
    </Modal>
  );
}
